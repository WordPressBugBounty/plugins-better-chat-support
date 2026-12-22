<?php

/**
 * WordPress privacy tools for chat visitors: personal data export and
 * erasure (Tools → Export / Erase Personal Data), plus suggested text for the
 * site's privacy policy.
 *
 * @package better-chat-support
 * @since   3.0.0
 */

namespace ThemeAtelier\BetterChatSupport\Chat;

if (! defined('ABSPATH')) {
    exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own tables.
class Privacy
{
    const PER_PAGE = 20;

    public static function init(): void
    {
        add_filter('wp_privacy_personal_data_exporters', [self::class, 'register_exporter']);
        add_filter('wp_privacy_personal_data_erasers', [self::class, 'register_eraser']);
        add_action('admin_init', [self::class, 'policy_text']);
    }

    public static function register_exporter(array $exporters): array
    {
        $exporters['better-chat-support'] = [
            'exporter_friendly_name' => __('Better Chat Support conversations', 'better-chat-support'),
            'callback'               => [self::class, 'export'],
        ];
        return $exporters;
    }

    public static function register_eraser(array $erasers): array
    {
        $erasers['better-chat-support'] = [
            'eraser_friendly_name' => __('Better Chat Support conversations', 'better-chat-support'),
            'callback'             => [self::class, 'erase'],
        ];
        return $erasers;
    }

    /** @return int[] Contact ids with this email. */
    private static function contact_ids(string $email): array
    {
        global $wpdb;
        if (! is_email($email) || ! Schema::is_current()) {
            return [];
        }
        return array_map('intval', $wpdb->get_col($wpdb->prepare('SELECT id FROM %i WHERE email = %s', Schema::table('contacts'), $email)));
    }

    /** One page = one conversation, so large histories export in steps. */
    public static function export(string $email, int $page = 1): array
    {
        global $wpdb;
        $ids = self::contact_ids($email);
        if (! $ids) {
            return ['data' => [], 'done' => true];
        }
        $in    = implode(',', array_fill(0, count($ids), '%d'));
        // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Values are passed as one array: table, ids, limit, offset.
        $convs = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM %i WHERE contact_id IN ($in) ORDER BY id ASC LIMIT %d OFFSET %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $in is a list of %d placeholders.
            array_merge([Schema::table('conversations')], $ids, [self::PER_PAGE, ($page - 1) * self::PER_PAGE])
        ), ARRAY_A);

        $data = [];
        if (1 === $page) {
            foreach ($ids as $id) {
                $c      = Store::get_contact($id);
                $data[] = [
                    'group_id'    => 'bcs-contact',
                    'group_label' => __('Chat contact', 'better-chat-support'),
                    'item_id'     => 'bcs-contact-' . $id,
                    'data'        => [
                        ['name' => __('Name', 'better-chat-support'), 'value' => $c['name']],
                        ['name' => __('Email', 'better-chat-support'), 'value' => $c['email']],
                        ['name' => __('First seen (UTC)', 'better-chat-support'), 'value' => $c['first_seen']],
                        ['name' => __('Last seen (UTC)', 'better-chat-support'), 'value' => $c['last_seen']],
                        ['name' => __('Browser', 'better-chat-support'), 'value' => (string) (json_decode((string) $c['meta'], true)['user_agent'] ?? '')],
                    ],
                ];
            }
        }
        foreach ($convs as $conv) {
            $lines = [];
            foreach (Store::messages_after((int) $conv['id'], 0, false, 200) as $m) {
                $who     = 'contact' === $m['sender_type'] ? __('You', 'better-chat-support') : (Format::agent_name((int) $m['sender_id']) ?: __('Support', 'better-chat-support'));
                $lines[] = $m['created_at'] . ' UTC – ' . $who . ': ' . $m['body'];
            }
            $data[] = [
                'group_id'    => 'bcs-conversations',
                'group_label' => __('Chat conversations', 'better-chat-support'),
                'item_id'     => 'bcs-conversation-' . $conv['id'],
                'data'        => [
                    ['name' => __('Started (UTC)', 'better-chat-support'), 'value' => $conv['created_at']],
                    ['name' => __('Page', 'better-chat-support'), 'value' => (string) $conv['source_url']],
                    ['name' => __('Messages', 'better-chat-support'), 'value' => implode("\n", $lines)],
                ],
            ];
        }
        return ['data' => $data, 'done' => count($convs) < self::PER_PAGE];
    }

    /** Deletes the contact, their conversations and messages (internal notes included). */
    public static function erase(string $email, int $page = 1): array
    {
        global $wpdb;
        $ids     = self::contact_ids($email);
        $removed = false;
        foreach ($ids as $id) {
            $convs = array_map('intval', $wpdb->get_col($wpdb->prepare('SELECT id FROM %i WHERE contact_id = %d', Schema::table('conversations'), $id)));
            foreach ($convs as $cid) {
                Attachments::delete_for_conversation($cid); // @since 3.1.0
                $wpdb->delete(Schema::table('messages'), ['conversation_id' => $cid], ['%d']);
                $wpdb->delete(Schema::table('conversations'), ['id' => $cid], ['%d']);
                wp_clear_scheduled_hook(Notifier::HOOK, [$cid, 'agent']);
                wp_clear_scheduled_hook(Notifier::HOOK, [$cid, 'contact']);
            }
            $wpdb->delete(Schema::table('contacts'), ['id' => $id], ['%d']);
            $removed = true;
        }
        return ['items_removed' => $removed, 'items_retained' => false, 'messages' => [], 'done' => true];
    }

    public static function policy_text(): void
    {
        if (! function_exists('wp_add_privacy_policy_content')) {
            return;
        }
        $text = '<p class="privacy-policy-tutorial">' . esc_html__('Suggested text for sites that use live chat. Edit it to match the questions you ask before a chat and who receives notifications.', 'better-chat-support') . '</p>'
            . '<strong class="privacy-policy-tutorial">' . esc_html__('Suggested text:', 'better-chat-support') . '</strong> '
            . '<p>' . esc_html__('When you use the chat on this site, we store the messages you send, the name and email address you choose to give, the page you started the chat on, your browser type, and when you were last active. We use this only to answer you. If you gave an email address, we may email you our reply. Your browser keeps a random key so you can return to the conversation; it is not used to track you. Chats are stored on this site and are not shared with a chat service. You can ask us to export or delete your chat data.', 'better-chat-support') . '</p>'
            . '<p>' . esc_html__('If you send a file in the chat, it is stored on this site with the conversation and only our team can open it. Photos are saved again without hidden data such as the location they were taken. Files are deleted with your chat data.', 'better-chat-support') . '</p>'
            . '<p>' . esc_html__('With each chat we keep a code made from your network address with a secret key of this site, not the address itself, so that we can block abuse. If we block a visitor, we keep such codes of their email address and network address so they cannot start new chats; a blocked network address is released after 7 days.', 'better-chat-support') . '</p>';
        wp_add_privacy_policy_content(__('Better Chat Support', 'better-chat-support'), wp_kses_post($text));
    }
}
