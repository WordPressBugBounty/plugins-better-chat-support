<?php

/**
 * Reads and writes contacts, conversations and messages.
 *
 * Message bodies are stored as plain text exactly as typed (valid UTF-8,
 * trimmed, length-capped) and must be escaped wherever they are output.
 * All times are UTC.
 *
 * @package better-chat-support
 * @since   3.0.0
 */

namespace ThemeAtelier\BetterChatSupport\Chat;

if (! defined('ABSPATH')) {
    exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own tables, read and written live (chat data must not be cached).
class Store
{
    const MAX_BODY     = 5000;
    const STATUSES     = ['open', 'pending', 'resolved', 'spam'];
    const SENDER_TYPES = ['contact', 'agent', 'bot', 'system'];

    public static function now(): string
    {
        return gmdate('Y-m-d H:i:s');
    }

    /** Clean a message body for storage, or return '' if nothing usable is left. */
    public static function clean_body($body): string
    {
        $body = wp_check_invalid_utf8((string) $body, true);
        $body = str_replace(["\r\n", "\r", "\0"], ["\n", "\n", ''], $body);
        $body = trim($body);
        if (mb_strlen($body) > self::MAX_BODY) {
            $body = mb_substr($body, 0, self::MAX_BODY);
        }
        return $body;
    }

    /* ---------- Contacts ---------- */

    public static function create_contact(array $data = []): int
    {
        global $wpdb;
        $now = self::now();
        $wpdb->insert(Schema::table('contacts'), [
            'uuid'       => wp_generate_uuid4(),
            'wp_user_id' => ! empty($data['wp_user_id']) ? (int) $data['wp_user_id'] : null,
            'name'       => mb_substr(sanitize_text_field($data['name'] ?? ''), 0, 190),
            'email'      => mb_substr(sanitize_email($data['email'] ?? ''), 0, 190),
            'meta'       => isset($data['meta']) ? wp_json_encode($data['meta']) : null,
            'first_seen' => $now,
            'last_seen'  => $now,
        ]);
        return (int) $wpdb->insert_id;
    }

    public static function get_contact(int $id): ?array
    {
        global $wpdb;
        $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE id = %d', Schema::table('contacts'), $id), ARRAY_A);
        return $row ?: null;
    }

    public static function touch_contact(int $id): void
    {
        global $wpdb;
        $wpdb->update(Schema::table('contacts'), ['last_seen' => self::now()], ['id' => $id]);
    }

    /* ---------- Conversations ---------- */

    /**
     * Start a conversation with its first message.
     *
     * @return array{conversation: array, message: array, token: string}
     */
    public static function start_conversation(int $contact_id, string $first_message, array $args = []): array
    {
        global $wpdb;
        $now   = self::now();
        $token = VisitorAuth::new_token();
        $wpdb->insert(Schema::table('conversations'), [
            'uuid'       => wp_generate_uuid4(),
            'contact_id' => $contact_id,
            'channel'    => sanitize_key($args['channel'] ?? 'web') ?: 'web',
            'status'     => 'open',
            'token_hash' => VisitorAuth::hash($token),
            'source_url' => isset($args['source_url']) ? esc_url_raw($args['source_url']) : null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $conversation_id = (int) $wpdb->insert_id;
        $message         = self::add_message($conversation_id, 'contact', $first_message);

        return [
            'conversation' => self::get_conversation($conversation_id),
            'message'      => $message,
            'token'        => $token,
        ];
    }

    public static function get_conversation(int $id): ?array
    {
        global $wpdb;
        $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE id = %d', Schema::table('conversations'), $id), ARRAY_A);
        return $row ?: null;
    }

    public static function get_conversation_by_uuid(string $uuid): ?array
    {
        global $wpdb;
        if (! wp_is_uuid($uuid, 4)) {
            return null;
        }
        $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE uuid = %s', Schema::table('conversations'), $uuid), ARRAY_A);
        return $row ?: null;
    }

    /**
     * Change status and/or assignee. Unknown keys and invalid values are ignored.
     *
     * @return array|null The updated conversation.
     */
    public static function update_conversation(int $id, array $changes): ?array
    {
        global $wpdb;
        $data = [];
        if (isset($changes['status']) && in_array($changes['status'], self::STATUSES, true)) {
            $data['status'] = $changes['status'];
        }
        if (isset($changes['handled_by']) && in_array($changes['handled_by'], ['bot', 'human'], true)) {
            $data['handled_by'] = $changes['handled_by'];
        }
        if (array_key_exists('assignee_id', $changes)) {
            $assignee = (int) $changes['assignee_id'];
            if (0 === $assignee) {
                $data['assignee_id'] = null;
            } elseif (user_can($assignee, Capabilities::MANAGE_CHATS)) {
                $data['assignee_id'] = $assignee;
            }
        }
        if ($data) {
            $data['updated_at'] = self::now();
            $wpdb->update(Schema::table('conversations'), $data, ['id' => $id]);
        }
        return self::get_conversation($id);
    }

    /**
     * Inbox list, newest activity first, with keyset paging.
     *
     * @param array $args status (open|pending|resolved|spam|all), assignee (int|'me'|'unassigned'),
     *                    search, before (cursor: a last_message_id), limit.
     * @return array{items: array[], next: ?string}
     */
    public static function list_conversations(array $args = []): array
    {
        global $wpdb;
        $c     = Schema::table('conversations');
        $k     = Schema::table('contacts');
        $where = ['1=1'];
        $vals  = [$c, $k]; // For the two %i table placeholders.

        $status = $args['status'] ?? 'open';
        if ('all' !== $status && in_array($status, self::STATUSES, true)) {
            $where[] = 'c.status = %s';
            $vals[]  = $status;
        } elseif ('all' === $status) {
            $where[] = "c.status <> 'spam'";
        }

        $assignee = $args['assignee'] ?? '';
        if ('me' === $assignee) {
            $where[] = 'c.assignee_id = %d';
            $vals[]  = get_current_user_id();
        } elseif ('unassigned' === $assignee) {
            $where[] = 'c.assignee_id IS NULL';
        } elseif (is_numeric($assignee) && (int) $assignee > 0) {
            $where[] = 'c.assignee_id = %d';
            $vals[]  = (int) $assignee;
        }

        if (! empty($args['search'])) {
            $like    = '%' . $wpdb->esc_like((string) $args['search']) . '%';
            $where[] = '(k.name LIKE %s OR k.email LIKE %s OR c.preview LIKE %s)';
            array_push($vals, $like, $like, $like);
        }

        // Message ids only increase, so last_message_id orders by activity
        // exactly, even when several messages share the same second.
        if (! empty($args['before']) && ctype_digit((string) $args['before'])) {
            $where[] = 'c.last_message_id < %d';
            $vals[]  = (int) $args['before'];
        }

        $limit  = max(1, min(100, (int) ($args['limit'] ?? 30)));
        $vals[] = $limit + 1;
        $sql    = 'SELECT c.*, k.name AS contact_name, k.email AS contact_email FROM %i c LEFT JOIN %i k ON k.id = c.contact_id WHERE '
            . implode(' AND ', $where) . ' ORDER BY c.last_message_id DESC LIMIT %d';
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $sql is built only from the fixed fragments above; every value is a placeholder.
        $rows = $wpdb->get_results($wpdb->prepare($sql, $vals), ARRAY_A);

        $next = null;
        if (count($rows) > $limit) {
            array_pop($rows);
            $last = end($rows);
            $next = (string) $last['last_message_id'];
        }
        return ['items' => $rows, 'next' => $next];
    }

    /**
     * Conversations changed at or after $since (UTC "Y-m-d H:i:s"). Inclusive,
     * so a client may see the same row twice; it should merge by id.
     */
    public static function changed_since(string $since, int $limit = 100): array
    {
        global $wpdb;
        return $wpdb->get_results($wpdb->prepare(
            'SELECT c.*, k.name AS contact_name, k.email AS contact_email FROM %i c LEFT JOIN %i k ON k.id = c.contact_id
            WHERE c.updated_at >= %s ORDER BY c.updated_at ASC, c.id ASC LIMIT %d',
            Schema::table('conversations'),
            Schema::table('contacts'),
            $since,
            max(1, min(500, $limit))
        ), ARRAY_A);
    }

    /** A contact's other conversations, newest first. */
    public static function contact_conversations(int $contact_id, int $exclude_id = 0, int $limit = 10): array
    {
        global $wpdb;
        return $wpdb->get_results($wpdb->prepare(
            'SELECT id, status, preview, last_message_at FROM %i WHERE contact_id = %d AND id <> %d ORDER BY last_message_id DESC LIMIT %d',
            Schema::table('conversations'),
            $contact_id,
            $exclude_id,
            max(1, min(50, $limit))
        ), ARRAY_A);
    }

    public static function unread_total(): int
    {
        global $wpdb;
        return (int) $wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(unread_agent), 0) FROM %i WHERE status IN ('open','pending')", Schema::table('conversations')));
    }

    /* ---------- Messages ---------- */

    /**
     * Add a message and update the conversation summary and unread counters.
     *
     * @return array|null The stored message, or null if the body was empty.
     */
    public static function add_message(int $conversation_id, string $sender_type, string $body, ?int $sender_id = null, bool $is_internal = false): ?array
    {
        global $wpdb;
        $body = self::clean_body($body);
        if ('' === $body || ! in_array($sender_type, self::SENDER_TYPES, true)) {
            return null;
        }
        $now = self::now();
        $wpdb->insert(Schema::table('messages'), [
            'conversation_id' => $conversation_id,
            'sender_type'     => $sender_type,
            'sender_id'       => $sender_id,
            'body'            => $body,
            'is_internal'     => $is_internal ? 1 : 0,
            'created_at'      => $now,
        ]);
        $message_id = (int) $wpdb->insert_id;
        if (! $message_id) {
            return null;
        }

        $c = Schema::table('conversations');
        if ($is_internal) {
            // Notes don't change what the visitor sees or the list order.
            $wpdb->query($wpdb->prepare("UPDATE %i SET updated_at = %s WHERE id = %d", $c, $now, $conversation_id));
        } else {
            $preview = mb_substr(preg_replace('/\s+/', ' ', $body), 0, 190);
            if ('contact' === $sender_type) {
                // A visitor writing again reopens a resolved conversation.
                $wpdb->query($wpdb->prepare(
                    "UPDATE %i SET last_message_id = %d, last_message_at = %s, preview = %s, unread_agent = unread_agent + 1,
                     status = IF(status = 'resolved', 'open', status), updated_at = %s WHERE id = %d",
                    $c, $message_id, $now, $preview, $now, $conversation_id
                ));
            } else {
                $wpdb->query($wpdb->prepare(
                    "UPDATE %i SET last_message_id = %d, last_message_at = %s, preview = %s, unread_contact = unread_contact + 1,
                     handled_by = %s, updated_at = %s WHERE id = %d",
                    $c, $message_id, $now, $preview, 'bot' === $sender_type ? 'bot' : 'human', $now, $conversation_id
                ));
            }
        }

        $message = self::get_message($message_id);
        /**
         * Fires after a chat message is stored (notifications, AI replies, integrations).
         *
         * @param array $message      Stored message row.
         * @param int   $conversation Conversation id.
         */
        do_action('better_chat_support_message_added', $message, $conversation_id);
        return $message;
    }

    public static function get_message(int $id): ?array
    {
        global $wpdb;
        $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE id = %d', Schema::table('messages'), $id), ARRAY_A);
        return $row ?: null;
    }

    /** Messages with id > $after, oldest first. */
    public static function messages_after(int $conversation_id, int $after = 0, bool $include_internal = false, int $limit = 100): array
    {
        global $wpdb;
        $table = Schema::table('messages');
        $limit = max(1, min(200, $limit));
        if ($include_internal) {
            return $wpdb->get_results($wpdb->prepare('SELECT * FROM %i WHERE conversation_id = %d AND id > %d ORDER BY id ASC LIMIT %d', $table, $conversation_id, $after, $limit), ARRAY_A);
        }
        return $wpdb->get_results($wpdb->prepare('SELECT * FROM %i WHERE conversation_id = %d AND id > %d AND is_internal = 0 ORDER BY id ASC LIMIT %d', $table, $conversation_id, $after, $limit), ARRAY_A);
    }

    /** The newest $limit messages, returned oldest first. */
    public static function latest_messages(int $conversation_id, bool $include_internal, int $limit = 50): array
    {
        global $wpdb;
        $table = Schema::table('messages');
        $limit = max(1, min(200, $limit));
        $rows  = $include_internal
            ? $wpdb->get_results($wpdb->prepare('SELECT * FROM %i WHERE conversation_id = %d ORDER BY id DESC LIMIT %d', $table, $conversation_id, $limit), ARRAY_A)
            : $wpdb->get_results($wpdb->prepare('SELECT * FROM %i WHERE conversation_id = %d AND is_internal = 0 ORDER BY id DESC LIMIT %d', $table, $conversation_id, $limit), ARRAY_A);
        return array_reverse($rows);
    }

    /** Mark the other side's messages as read by $reader ('agent' or 'contact'). */
    public static function mark_read(int $conversation_id, string $reader): void
    {
        global $wpdb;
        $now = self::now();
        $m   = Schema::table('messages');
        $c   = Schema::table('conversations');
        if ('agent' === $reader) {
            $wpdb->query($wpdb->prepare("UPDATE %i SET read_at = %s WHERE conversation_id = %d AND sender_type = 'contact' AND read_at IS NULL", $m, $now, $conversation_id));
            $wpdb->query($wpdb->prepare("UPDATE %i SET unread_agent = 0, updated_at = %s WHERE id = %d AND unread_agent > 0", $c, $now, $conversation_id));
        } else {
            $wpdb->query($wpdb->prepare("UPDATE %i SET read_at = %s WHERE conversation_id = %d AND sender_type IN ('agent','bot') AND is_internal = 0 AND read_at IS NULL", $m, $now, $conversation_id));
            $wpdb->query($wpdb->prepare("UPDATE %i SET unread_contact = 0 WHERE id = %d", $c, $conversation_id));
        }
    }
}
