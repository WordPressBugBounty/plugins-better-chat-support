<?php

/**
 * Tells sites that upgraded from 2.x about live chat. Their Messenger bubble
 * keeps working until they turn live chat on themselves.
 *
 * @package better-chat-support
 * @since   3.0.0
 */

namespace ThemeAtelier\BetterChatSupport\Admin\Helpers;

use ThemeAtelier\BetterChatSupport\Chat\Chat;

if (! defined('ABSPATH')) {
    exit;
}

class LiveChatNotice
{
    const OPTION = 'better_chat_support_live_chat_notice';
    const ACTION = 'better_chat_support_live_chat_notice';

    public function __construct()
    {
        add_action('admin_notices', [$this, 'render']);
        add_action('wp_ajax_' . self::ACTION, [$this, 'dismiss']);
    }

    private function should_show(): bool
    {
        if (! current_user_can('manage_options') || Chat::enabled() || get_option(self::OPTION)) {
            return false;
        }
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if (! $screen || 'mcs-live-chat' === \ThemeAtelier\BetterChatSupport\Admin\Dashboard::page_slug($screen)) {
            return false;
        }
        return in_array($screen->id, ['dashboard', 'plugins'], true) || '' !== \ThemeAtelier\BetterChatSupport\Admin\Dashboard::page_slug($screen);
    }

    public function render(): void
    {
        if (! $this->should_show()) {
            return;
        }
        $url = admin_url('admin.php?page=mcs-live-chat#/live-chat');
        ?>
        <div id="bcs-live-chat-notice" class="notice notice-info is-dismissible">
            <p><strong><?php esc_html_e('New in Better Chat Support 3.0: live chat on your own site', 'better-chat-support'); ?></strong></p>
            <p><?php esc_html_e('Visitors can chat with you without leaving your site, and you reply from an inbox in WordPress. Missed messages reach you by email. Your Messenger bubble keeps working until you turn live chat on.', 'better-chat-support'); ?></p>
            <p><a class="button button-primary" href="<?php echo esc_url($url); ?>"><?php esc_html_e('Try live chat', 'better-chat-support'); ?></a></p>
        </div>
        <script>
            (function() {
                var box = document.getElementById('bcs-live-chat-notice');
                if (!box) return;
                box.addEventListener('click', function(e) {
                    if (!e.target.closest('.notice-dismiss')) return;
                    fetch(<?php echo wp_json_encode(admin_url('admin-ajax.php')); ?>, {
                        method: 'POST',
                        credentials: 'same-origin',
                        body: new URLSearchParams({
                            action: <?php echo wp_json_encode(self::ACTION); ?>,
                            nonce: <?php echo wp_json_encode(wp_create_nonce(self::ACTION)); ?>
                        })
                    });
                });
            })();
        </script>
        <?php
    }

    public function dismiss(): void
    {
        check_ajax_referer(self::ACTION, 'nonce');
        if (! current_user_can('manage_options')) {
            wp_send_json_error(null, 403);
        }
        update_option(self::OPTION, time(), false);
        wp_send_json_success();
    }
}
