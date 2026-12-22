<?php

/**
 * Entry point for the live chat module.
 *
 * @package better-chat-support
 * @since   3.0.0
 */

namespace ThemeAtelier\BetterChatSupport\Chat;

if (! defined('ABSPATH')) {
    exit;
}

class Chat
{
    /** Activation hook: create tables and grant the agent capability. */
    public static function activate(): void
    {
        // A brand-new install starts with live chat on. Sites upgrading from
        // 2.x keep their Messenger bubble until they turn it on themselves.
        $fresh = false === get_option('better_chat_support_version') && false === get_option('mcs-opt') && false === get_option(Settings::OPTION);
        if ($fresh) {
            update_option(Settings::OPTION, array_merge(Settings::defaults(), ['enabled' => true, 'schema' => Settings::SCHEMA]), true);
        }
        Schema::maybe_upgrade();
        Capabilities::grant();
    }

    /**
     * Whether visitors can start chats. Off until the site owner turns it on,
     * so the public endpoints accept nothing on sites that don't use live chat.
     */
    public static function enabled(): bool
    {
        return (bool) apply_filters('better_chat_support_live_chat_enabled', (bool) Settings::get()['enabled']);
    }

    /** "Chats" in the admin bar with the unread count, for agents. */
    public static function admin_bar(\WP_Admin_Bar $bar): void
    {
        if (! self::enabled() || ! Capabilities::current_user_can_manage()) {
            return;
        }
        $unread = Store::unread_total();
        $title  = '<span class="ab-icon dashicons dashicons-format-chat" style="top:2px"></span>'
            . '<span class="ab-label">' . esc_html__('Chats', 'better-chat-support') . '</span>';
        // Always printed (hidden at zero) so the Inbox can update it live.
        $title .= ' <span class="bcs-ab-count" style="display:' . ($unread > 0 ? 'inline-block' : 'none') . ';min-width:18px;padding:0 5px;border-radius:9px;background:#d63638;color:#fff;font-size:11px;line-height:18px;text-align:center;margin-left:4px">' . (int) $unread . '</span>';
        $bar->add_node([
            'id'    => 'bcs-inbox',
            'title' => $title,
            'href'  => admin_url('admin.php?page=mcs-inbox'),
            'meta'  => ['title' => sprintf(/* translators: %d: unread messages */ _n('%d unread chat message', '%d unread chat messages', $unread, 'better-chat-support'), $unread)],
        ]);
    }

    public static function init(): void
    {
        // Covers updates and network-activated sites, which don't run the
        // activation hook for every site. Both checks read an autoloaded
        // option, so they cost nothing once done.
        add_action('init', [Schema::class, 'maybe_upgrade'], 5);
        add_action('init', [Capabilities::class, 'maybe_grant'], 5);

        Widget::init();
        Notifier::init();
        Transcript::init();
        Attachments::init();
        Privacy::init();

        add_action('rest_api_init', function () {
            (new Rest\PublicController())->register_routes();
            (new Rest\InboxController())->register_routes();
            Settings::register_routes();
        });

        add_action('admin_bar_menu', [self::class, 'admin_bar'], 80);

        do_action('better_chat_support_chat_loaded');
    }
}
