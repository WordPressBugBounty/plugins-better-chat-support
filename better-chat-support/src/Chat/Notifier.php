<?php

/**
 * Email notifications for live chat.
 *
 * - Agents: when a visitor message is still unread after the delay (a new
 *   chat or a follow-up), email the assignee, or everyone who can answer chats
 *   if nobody is assigned. Unread messages are batched into one email.
 * - Visitors: when an agent reply is still unread after the delay, email it to
 *   the visitor (if they gave an address) with a link that reopens the chat.
 *
 * Checks run from WP-Cron, never during the visitor's request. Each side keeps
 * the id of the last message emailed, so nothing is sent twice.
 *
 * @package better-chat-support
 * @since   3.0.0
 */

namespace ThemeAtelier\BetterChatSupport\Chat;

if (! defined('ABSPATH')) {
    exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own tables, read live.
class Notifier
{
    const HOOK      = 'better_chat_support_notify';
    const MAX_ITEMS = 5;

    public static function init(): void
    {
        add_action('better_chat_support_message_added', [self::class, 'on_message'], 10, 2);
        add_action(self::HOOK, [self::class, 'run'], 10, 2);
    }

    /** Schedule a check for the other side when a message is stored. */
    public static function on_message(?array $message, int $conversation_id): void
    {
        if (! $message || ! empty($message['is_internal'])) {
            return;
        }
        $side = 'contact' === $message['sender_type'] ? 'agent' : 'contact';
        $at   = time() + 60 * (int) Settings::get()['notify_delay'];
        // One pending check per conversation and side is enough: it sends
        // everything still unread when it runs.
        if (! wp_next_scheduled(self::HOOK, [$conversation_id, $side])) {
            wp_schedule_single_event($at, self::HOOK, [$conversation_id, $side]);
        }
    }

    public static function run($conversation_id, $side): void
    {
        $conversation = Store::get_conversation((int) $conversation_id);
        if (! $conversation || 'spam' === $conversation['status']) {
            return;
        }
        'agent' === $side ? self::notify_agents($conversation) : self::notify_contact($conversation);
    }

    /** Unread messages from one side after the last one emailed. */
    private static function unread(array $conversation, array $senders, int $after): array
    {
        global $wpdb;
        $table = Schema::table('messages');
        $id    = (int) $conversation['id'];
        // Two fixed queries rather than a built IN() list.
        if (['contact'] === $senders) {
            return $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM %i WHERE conversation_id = %d AND id > %d AND is_internal = 0 AND read_at IS NULL AND sender_type = 'contact' ORDER BY id ASC",
                $table, $id, $after
            ), ARRAY_A);
        }
        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM %i WHERE conversation_id = %d AND id > %d AND is_internal = 0 AND read_at IS NULL AND sender_type IN ('agent','bot') ORDER BY id ASC",
            $table, $id, $after
        ), ARRAY_A);
    }

    private static function mark_notified(int $conversation_id, string $column, int $message_id): void
    {
        global $wpdb;
        $wpdb->update(Schema::table('conversations'), [$column => $message_id], ['id' => $conversation_id]);
    }

    /** @return string[] */
    public static function agent_recipients(array $conversation): array
    {
        $settings = Settings::get();
        if ('off' === $settings['notify_agents']) {
            return [];
        }
        $emails = [];
        if ('assignee' === $settings['notify_agents'] && ! empty($conversation['assignee_id'])) {
            $user = get_userdata((int) $conversation['assignee_id']);
            if ($user) {
                $emails[] = $user->user_email;
            }
        }
        // The chat's department, when it has agents or an address (3.1).
        if (! $emails && ! empty($conversation['department_id'])) {
            $emails = Departments::emails((int) $conversation['department_id']);
        }
        if (! $emails) {
            foreach (get_users(['capability' => Capabilities::MANAGE_CHATS, 'fields' => ['user_email'], 'number' => 50]) as $u) {
                $emails[] = $u->user_email;
            }
        }
        foreach (preg_split('/\s*,\s*/', (string) $settings['notify_extra'], -1, PREG_SPLIT_NO_EMPTY) as $extra) {
            $emails[] = $extra;
        }
        $emails = array_values(array_unique(array_filter($emails, 'is_email')));
        /**
         * Filter who gets emailed about a visitor message.
         *
         * @param string[] $emails       Addresses.
         * @param array    $conversation Conversation row.
         */
        return (array) apply_filters('better_chat_support_agent_notification_recipients', $emails, $conversation);
    }

    public static function notify_agents(array $conversation): bool
    {
        $messages = self::unread($conversation, ['contact'], (int) $conversation['agent_notified_id']);
        $to       = $messages ? self::agent_recipients($conversation) : [];
        if (! $to) {
            return false;
        }
        $contact = Store::get_contact((int) $conversation['contact_id']) ?: [];
        $who     = $contact['name'] ?? '' ?: ($contact['email'] ?? '' ?: __('A visitor', 'better-chat-support'));
        $is_new  = 0 === (int) $conversation['agent_notified_id'] && (int) $messages[0]['id'] === self::first_message_id((int) $conversation['id']);
        $site    = wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES);
        $subject = $is_new
            /* translators: 1: site name, 2: visitor name */
            ? sprintf(__('[%1$s] New chat from %2$s', 'better-chat-support'), $site, $who)
            /* translators: 1: site name, 2: visitor name */
            : sprintf(__('[%1$s] New message from %2$s', 'better-chat-support'), $site, $who);

        $lines = [];
        if (! empty($contact['email'])) {
            /* translators: %s: email address */
            $lines[] = sprintf(__('Email: %s', 'better-chat-support'), $contact['email']);
        }
        if (! empty($conversation['source_url'])) {
            /* translators: %s: page URL */
            $lines[] = sprintf(__('Started on: %s', 'better-chat-support'), $conversation['source_url']);
        }

        $html = Email::render([
            /* translators: %s: visitor name */
            'heading'  => sprintf(__('%s is waiting for a reply', 'better-chat-support'), $who),
            'messages' => self::shape($messages),
            'details'  => $lines,
            'button'   => [__('Reply in the inbox', 'better-chat-support'), admin_url('admin.php?page=mcs-inbox#/inbox?c=' . (int) $conversation['id'])],
            'footer'   => __('You get this because you can answer chats on this site. Change who is notified under Better Chat Support → Live Chat.', 'better-chat-support'),
        ]);

        $headers = ['Content-Type: text/html; charset=UTF-8'];
        if (! empty($contact['email'])) {
            $headers[] = 'Reply-To: ' . self::header_safe($who) . ' <' . $contact['email'] . '>';
        }
        $sent = wp_mail($to, $subject, $html, $headers);
        if ($sent) {
            self::mark_notified((int) $conversation['id'], 'agent_notified_id', (int) end($messages)['id']);
        }
        return $sent;
    }

    public static function notify_contact(array $conversation): bool
    {
        $settings = Settings::get();
        $contact  = Store::get_contact((int) $conversation['contact_id']) ?: [];
        if (empty($settings['email_visitors']) || empty($contact['email']) || ! is_email($contact['email'])) {
            return false;
        }
        $messages = self::unread($conversation, ['agent', 'bot'], (int) $conversation['contact_notified_id']);
        if (! $messages) {
            return false;
        }
        $site  = wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES);
        $title = $settings['title'] ?: $site;
        $page  = ! empty($conversation['source_url']) ? $conversation['source_url'] : home_url('/');
        $link  = strtok($page, '#') . '#bcs-chat=' . $conversation['uuid'] . '.' . VisitorAuth::email_token($conversation['uuid']);

        $html = Email::render([
            /* translators: %s: chat title or site name */
            'heading'  => sprintf(__('%s replied to your message', 'better-chat-support'), $title),
            'messages' => self::shape($messages),
            'button'   => [__('Continue the chat', 'better-chat-support'), $link],
            /* translators: %s: site name */
            'footer'   => sprintf(__('You get this because you started a chat on %s and left this email address.', 'better-chat-support'), $site),
        ]);
        /* translators: 1: site name, 2: chat title */
        $subject = sprintf(__('[%1$s] New reply from %2$s', 'better-chat-support'), $site, $title);
        $sent    = wp_mail($contact['email'], $subject, $html, ['Content-Type: text/html; charset=UTF-8']);
        if ($sent) {
            self::mark_notified((int) $conversation['id'], 'contact_notified_id', (int) end($messages)['id']);
        }
        return $sent;
    }

    private static function first_message_id(int $conversation_id): int
    {
        global $wpdb;
        return (int) $wpdb->get_var($wpdb->prepare('SELECT MIN(id) FROM %i WHERE conversation_id = %d', Schema::table('messages'), $conversation_id));
    }

    /** The last few messages for the email body. */
    private static function shape(array $messages): array
    {
        $out = [];
        foreach (array_slice($messages, -self::MAX_ITEMS) as $m) {
            $out[] = [
                'name' => 'contact' === $m['sender_type'] ? '' : Format::agent_name((int) $m['sender_id']),
                'body' => $m['body'],
                'time' => $m['created_at'],
            ];
        }
        return $out;
    }

    /** Names in mail headers: no line breaks, quotes or angle brackets. */
    private static function header_safe(string $s): string
    {
        return trim(str_replace(["\r", "\n", '"', '<', '>'], ' ', $s));
    }
}
