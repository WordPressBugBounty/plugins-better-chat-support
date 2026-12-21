<?php

/**
 * Shapes database rows for the REST API.
 *
 * @package better-chat-support
 * @since   3.0.0
 */

namespace ThemeAtelier\BetterChatSupport\Chat;

if (! defined('ABSPATH')) {
    exit;
}

class Format
{
    /** "Y-m-d H:i:s" UTC → ISO 8601, or null. */
    public static function time(?string $mysql): ?string
    {
        return $mysql ? str_replace(' ', 'T', $mysql) . 'Z' : null;
    }

    /** Public name for an agent: first name, else display name. */
    public static function agent_name(?int $user_id): string
    {
        $user = $user_id ? get_userdata($user_id) : false;
        if (! $user) {
            return '';
        }
        return $user->first_name ?: $user->display_name;
    }

    /** Display name for a message's sender (agents: first name; the bot: filterable). */
    public static function sender_name(array $m): string
    {
        if ('agent' === $m['sender_type']) {
            return self::agent_name((int) $m['sender_id']);
        }
        if ('bot' === $m['sender_type']) {
            /** Filter the name shown on assistant (bot) messages. @since 3.0.0 */
            return (string) apply_filters('better_chat_support_bot_name', __('Assistant', 'better-chat-support'));
        }
        return '';
    }

    /** A message as a visitor sees it (no internal notes, no ids of staff). */
    public static function message_for_visitor(array $m): array
    {
        return [
            'id'         => (int) $m['id'],
            'sender'     => $m['sender_type'],
            'name'       => self::sender_name($m),
            'body'       => $m['body'],
            'created_at' => self::time($m['created_at']),
            'read'       => null !== $m['read_at'],
        ];
    }

    public static function message_for_agent(array $m): array
    {
        return [
            'id'          => (int) $m['id'],
            'sender'      => $m['sender_type'],
            'sender_id'   => $m['sender_id'] ? (int) $m['sender_id'] : null,
            'name'        => self::sender_name($m),
            'body'        => $m['body'],
            'is_internal' => (bool) $m['is_internal'],
            'created_at'  => self::time($m['created_at']),
            'read_at'     => self::time($m['read_at']),
        ];
    }

    public static function conversation_for_visitor(array $c): array
    {
        return [
            'id'             => $c['uuid'],
            'status'         => $c['status'],
            'unread'         => (int) $c['unread_contact'],
            'last_message_id' => (int) $c['last_message_id'],
        ];
    }

    public static function conversation_for_agent(array $c): array
    {
        return [
            'id'              => (int) $c['id'],
            'uuid'            => $c['uuid'],
            'status'          => $c['status'],
            'channel'         => $c['channel'],
            'assignee_id'     => $c['assignee_id'] ? (int) $c['assignee_id'] : null,
            'handled_by'      => $c['handled_by'],
            'contact'         => [
                'id'    => (int) $c['contact_id'],
                'name'  => $c['contact_name'] ?? '',
                'email' => $c['contact_email'] ?? '',
            ],
            'preview'         => $c['preview'],
            'source_url'      => $c['source_url'],
            'unread'          => (int) $c['unread_agent'],
            'last_message_id' => (int) $c['last_message_id'],
            'last_message_at' => self::time($c['last_message_at']),
            'created_at'      => self::time($c['created_at']),
            'updated_at'      => self::time($c['updated_at']),
        ];
    }
}
