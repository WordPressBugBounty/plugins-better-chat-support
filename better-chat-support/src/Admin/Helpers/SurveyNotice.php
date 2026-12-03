<?php

/**
 * One-question survey about the 3.0 direction (AI live chat and inbox).
 *
 * Nothing is sent from this site. Each answer is a link that opens a page on
 * themeatelier.net in a new tab, with the answer in the URL; the visit only
 * happens if the admin clicks. The answer is also kept locally so the notice
 * stops showing.
 *
 * @package better-chat-support
 * @since   2.6.4
 */

namespace ThemeAtelier\BetterChatSupport\Admin\Helpers;

if (! defined('ABSPATH')) {
    exit;
}

class SurveyNotice
{
    const OPTION = 'better_chat_support_survey_notice';
    const ACTION = 'better_chat_support_survey_notice';

    public function __construct()
    {
        add_action('admin_notices', [$this, 'render']);
        add_action('wp_ajax_' . self::ACTION, [$this, 'dismiss']);
    }

    /**
     * Base URL each answer opens. Filterable so it can point to another page.
     */
    public static function survey_url(): string
    {
        return (string) apply_filters('better_chat_support_survey_url', 'https://themeatelier.net/better-chat-support-live-chat/');
    }

    private function should_show(): bool
    {
        if (! current_user_can('manage_options')) {
            return false;
        }
        $state = get_option(self::OPTION, []);
        if (! empty($state['dismissed'])) {
            return false;
        }
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if (! $screen) {
            return false;
        }
        // Dashboard, Plugins, and the plugin's own pages only.
        return in_array($screen->id, ['dashboard', 'plugins'], true) || false !== strpos($screen->id, 'mcs');
    }

    public function render()
    {
        if (! $this->should_show()) {
            return;
        }

        $answers = [
            'yes'   => __('Yes, I would use it', 'better-chat-support'),
            'maybe' => __('Maybe, tell me more', 'better-chat-support'),
            'no'    => __('No, the Messenger button is enough', 'better-chat-support'),
        ];
        $base = self::survey_url();
?>
        <div id="bcs-survey-notice" class="notice notice-info is-dismissible">
            <p><strong><?php esc_html_e('Better Chat Support: quick question', 'better-chat-support'); ?></strong></p>
            <p><?php esc_html_e('We are building free live chat for WordPress. Visitors chat on your site, an AI assistant answers from your own content, and you reply from a WordPress inbox. There are no monthly fees, and conversations stay in your database. Would you use it?', 'better-chat-support'); ?></p>
            <p>
                <?php foreach ($answers as $key => $label) : ?>
                    <a href="<?php echo esc_url(add_query_arg(['answer' => $key, 'utm_source' => 'better_chat_support', 'utm_medium' => 'survey_notice'], $base)); ?>"
                        class="button <?php echo 'yes' === $key ? 'button-primary' : ''; ?>"
                        data-bcs-answer="<?php echo esc_attr($key); ?>"
                        target="_blank" rel="noopener"><?php echo esc_html($label); ?></a>
                <?php endforeach; ?>
            </p>
            <p class="description"><?php esc_html_e('Each answer opens a page on themeatelier.net in a new tab. Nothing is sent from this site.', 'better-chat-support'); ?></p>
        </div>
        <script>
            (function() {
                var box = document.getElementById('bcs-survey-notice');
                if (!box) return;
                var save = function(answer) {
                    var body = new URLSearchParams({
                        action: <?php echo wp_json_encode(self::ACTION); ?>,
                        nonce: <?php echo wp_json_encode(wp_create_nonce(self::ACTION)); ?>,
                        answer: answer
                    });
                    fetch(<?php echo wp_json_encode(admin_url('admin-ajax.php')); ?>, {
                        method: 'POST',
                        credentials: 'same-origin',
                        keepalive: true,
                        body: body
                    });
                };
                box.addEventListener('click', function(e) {
                    var link = e.target.closest('[data-bcs-answer]');
                    if (link) {
                        save(link.getAttribute('data-bcs-answer'));
                        box.style.display = 'none';
                    } else if (e.target.closest('.notice-dismiss')) {
                        save('dismissed');
                    }
                });
            })();
        </script>
<?php
    }

    public function dismiss()
    {
        check_ajax_referer(self::ACTION, 'nonce');
        if (! current_user_can('manage_options')) {
            wp_send_json_error(null, 403);
        }
        $answer = isset($_POST['answer']) ? sanitize_key(wp_unslash($_POST['answer'])) : '';
        if (! in_array($answer, ['yes', 'maybe', 'no', 'dismissed'], true)) {
            $answer = 'dismissed';
        }
        update_option(self::OPTION, ['dismissed' => true, 'answer' => $answer, 'time' => time()], false);
        wp_send_json_success();
    }
}
