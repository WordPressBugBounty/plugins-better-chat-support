<?php

/**
 * Chat transcripts by email: on a visitor's request, from the Inbox, or (setting) when a chat is resolved.
 *
 * Only ever sent to the conversation's contact email. A visitor who left none may add one with the
 * request, but only after a person on the team has replied, and the limits run before it is saved: a
 * script can't start a chat with its own text and have it mailed to an address it picks. Internal notes
 * are never included.
 *
 * @package better-chat-support
 * @since   3.1.0
 */

namespace ThemeAtelier\BetterChatSupport\Chat;

use ThemeAtelier\BetterChatSupport\Admin\Analytics\RateLimiter;

if (! defined('ABSPATH')) {
    exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own tables, read live.
class Transcript
{
    /** Most messages in one transcript (the newest ones). */
    const MAX_MESSAGES = 200;

    public static function init(): void
    {
        add_action('better_chat_support_conversation_status_changed', [self::class, 'on_status'], 10, 2);
    }

    /** "Email a transcript when a chat is resolved" setting. */
    public static function on_status(array $conversation, string $old_status): void
    {
        if ('resolved' !== $conversation['status'] || 'resolved' === $old_status || 'spam' === $old_status) {
            return;
        }
        if (! empty(Settings::get()['transcript_on_resolve'])) {
            self::send($conversation, 'resolved');
        }
    }

    /**
     * Visitor requests are limited: one per conversation every 10 minutes, and a site-wide ceiling per hour.
     * Agents and the "on resolve" setting are not limited.
     */
    public static function visitor_may_send(array $conversation): bool
    {
        $key = 'bcs_tr_' . $conversation['uuid']; // uuid, not id: ids restart if the tables are recreated.
        if (get_transient($key)) {
            return false;
        }
        $site_limit = (int) apply_filters('better_chat_support_transcript_site_limit', 50);
        if (! RateLimiter::allow_global('chat_transcript', $site_limit, HOUR_IN_SECONDS)) {
            return false;
        }
        set_transient($key, 1, 10 * MINUTE_IN_SECONDS);
        return true;
    }

    /**
     * Email the conversation to its contact.
     *
     * @param string $by visitor | agent | resolved (for the hook only).
     * @return bool|\WP_Error True when wp_mail accepted it.
     */
    public static function send(array $conversation, string $by = 'agent')
    {
        $contact = Store::get_contact((int) $conversation['contact_id']) ?: [];
        $email   = (string) ($contact['email'] ?? '');
        if (! $email || ! is_email($email)) {
            return new \WP_Error('bcs_no_email', __('This visitor has not left an email address.', 'better-chat-support'), ['status' => 409]);
        }
        $messages = Store::latest_messages((int) $conversation['id'], false, self::MAX_MESSAGES);
        if (! $messages) {
            return new \WP_Error('bcs_empty', __('There is nothing to send yet.', 'better-chat-support'), ['status' => 409]);
        }

        $settings = Settings::get();
        $site     = wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES);
        $title    = $settings['title'] ?: $site;
        $page     = ! empty($conversation['source_url']) ? $conversation['source_url'] : home_url('/');
        $link     = strtok($page, '#') . '#bcs-chat=' . $conversation['uuid'] . '.' . VisitorAuth::email_token($conversation['uuid']);
        $you      = __('You', 'better-chat-support');

        $items = [];
        foreach ($messages as $m) {
            $time    = wp_date(get_option('date_format') . ' ' . get_option('time_format'), strtotime($m['created_at'] . ' UTC'));
            $name    = 'contact' === $m['sender_type'] ? $you : (Format::sender_name($m) ?: $title);
            $items[] = ['name' => $name . ' · ' . $time, 'body' => $m['body'], 'time' => $m['created_at']];
        }

        $html = Email::render([
            /* translators: %s: chat title or site name */
            'heading'  => sprintf(__('Your chat with %s', 'better-chat-support'), $title),
            'details'  => [
                /* translators: %s: date the chat started */
                sprintf(__('Started %s', 'better-chat-support'), wp_date(get_option('date_format'), strtotime($conversation['created_at'] . ' UTC'))),
            ],
            'messages' => $items,
            'button'   => [__('Continue the chat', 'better-chat-support'), $link],
            /* translators: %s: site name */
            'footer'   => sprintf(__('A copy of your chat on %s. Reply in the chat, not to this email.', 'better-chat-support'), $site),
        ]);
        /* translators: 1: site name, 2: chat title */
        $subject = sprintf(__('[%1$s] Your chat with %2$s', 'better-chat-support'), $site, $title);
        $sent    = wp_mail($email, $subject, $html, ['Content-Type: text/html; charset=UTF-8']);

        /**
         * Fires after a transcript was handed to wp_mail.
         *
         * @param array  $conversation Conversation row.
         * @param string $by           visitor | agent | resolved.
         * @param bool   $sent         What wp_mail returned.
         * @since 3.1.0
         */
        do_action('better_chat_support_transcript_sent', $conversation, $by, (bool) $sent);
        return $sent ? true : new \WP_Error('bcs_mail_failed', __('The email could not be sent. Check your site’s email settings.', 'better-chat-support'), ['status' => 500]);
    }
}
