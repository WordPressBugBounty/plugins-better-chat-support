<?php

/**
 * Front-end live chat widget: a small launcher script plus its config.
 * The chat window (chat.js) is loaded by the launcher on first use.
 *
 * The config contains nothing user-specific, so pages stay cacheable.
 *
 * @package better-chat-support
 * @since   3.0.0
 */

namespace ThemeAtelier\BetterChatSupport\Chat;

use ThemeAtelier\BetterChatSupport\Includes\Helpers;

if (! defined('ABSPATH')) {
    exit;
}

class Widget
{
    const HANDLE = 'bcs-chat-launcher';

    public static function init(): void
    {
        add_action('wp_enqueue_scripts', [self::class, 'enqueue'], 20);
    }

    public static function enqueue(): void
    {
        if (! Chat::enabled() || is_admin()) {
            return;
        }
        $chat = Settings::get();
        // The chat's own page rules (copied once from the Messenger page in 3.0).
        if (! Helpers::should_display_element($chat['rules'])) {
            return;
        }

        $base = BETTER_CHAT_SUPPORT_DIR_URL . 'src/Frontend/assets/widget/';
        // WordPress before 6.3 reads the array as "in footer = true".
        wp_enqueue_script(self::HANDLE, $base . 'launcher.js', [], BETTER_CHAT_SUPPORT_VERSION, ['in_footer' => true, 'strategy' => 'defer']);
        wp_add_inline_script(self::HANDLE, 'window.bcsChatConfig = ' . wp_json_encode(self::config()) . ';', 'before');
    }

    /**
     * The hours' time zone as an IANA name the browser understands. Empty means
     * the site's time zone; a whole-hour UTC offset ("+06:00") becomes
     * "Etc/GMT-6". Anything else stays empty, and the widget then uses the
     * visitor's clock.
     */
    public static function timezone(string $tz): string
    {
        if ('' === $tz) {
            $tz = wp_timezone_string();
        }
        if (in_array($tz, timezone_identifiers_list(), true)) {
            return $tz;
        }
        if (preg_match('/^([+-])(\d{2}):00$/', $tz, $m)) {
            $h = (int) $m[2];
            if (0 === $h) {
                return 'UTC';
            }
            // Etc/GMT signs are reversed: UTC+6 is Etc/GMT-6.
            return 'Etc/GMT' . ('+' === $m[1] ? '-' : '+') . $h;
        }
        return '';
    }

    /**
     * The widget config for the admin Live Chat preview: the saved settings
     * plus what the page needs to redraw it as fields change.
     */
    public static function preview_config(): array
    {
        $config = self::config();
        $config['preview']  = true;
        $config['siteName'] = wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES);
        $config['siteTimezone'] = self::timezone('');
        $config['defaultGreeting'] = __('Hi there! How can we help?', 'better-chat-support');
        $config['launcherJs'] = BETTER_CHAT_SUPPORT_DIR_URL . 'src/Frontend/assets/widget/launcher.js?ver=' . rawurlencode(BETTER_CHAT_SUPPORT_VERSION);
        $config['i18n']['previewReply'] = __('Thanks! This is a preview, so nothing was sent. Real replies from the Inbox show up here.', 'better-chat-support');
        return $config;
    }

    /** Settings for the widget. Pro and add-ons extend it with the filter below. */
    public static function config(): array
    {
        $chat  = Settings::get();
        $fb_id = trim((string) $chat['messenger']);

        $channels = [];
        if ('' !== $fb_id) {
            $channels[] = ['type' => 'messenger', 'label' => 'Messenger', 'url' => 'https://m.me/' . rawurlencode($fb_id)];
        }
        if ('' !== $chat['whatsapp']) {
            $channels[] = ['type' => 'whatsapp', 'label' => 'WhatsApp', 'url' => 'https://wa.me/' . $chat['whatsapp']];
        }
        if ('' !== $chat['telegram']) {
            $channels[] = ['type' => 'telegram', 'label' => 'Telegram', 'url' => 'https://t.me/' . $chat['telegram']];
        }

        $config = [
            'version'  => BETTER_CHAT_SUPPORT_VERSION,
            'restUrl'  => esc_url_raw(rest_url(Rest\PublicController::NS . '/chat/')),
            'chatJs'   => BETTER_CHAT_SUPPORT_DIR_URL . 'src/Frontend/assets/widget/chat.js?ver=' . rawurlencode(BETTER_CHAT_SUPPORT_VERSION),
            'position' => 'left' === $chat['position'] ? 'left' : 'right',
            'offset'   => ['x' => (int) $chat['offset_x'], 'y' => (int) $chat['offset_y']],
            'device'   => $chat['device'],
            'color'    => $chat['color'],
            'color2'   => $chat['color2'],
            'title'    => $chat['title'] ?: wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES),
            'subtitle' => $chat['subtitle'],
            'avatar'   => $chat['avatar'] ? esc_url_raw($chat['avatar']) : '',
            'greeting' => $chat['greeting'] ? trim(wp_strip_all_tags(Helpers::replacement_vars($chat['greeting']))) : __('Hi there! How can we help?', 'better-chat-support'),
            'timezone' => self::timezone((string) $chat['timezone']),
            'hours'    => json_decode(Helpers::user_availability($chat['hours']), true),
            'prechat'  => [
                'name'  => $chat['ask_name'],   // off | optional | required
                'email' => $chat['ask_email'],  // off | optional | required (always required when away)
            ],
            // Shown as a required checkbox before the first message when set.
            'consent'  => $chat['consent_text'],
            // Push bcs_* events (names only, no visitor data) to window.dataLayer
            // when Google Tag Manager or gtag.js is on the page.
            'dataLayer' => (bool) apply_filters('better_chat_support_datalayer', true),
            'channels' => $channels,
            'rating'   => ! empty($chat['ask_rating']),
            // Departments to choose from in the pre-chat form (only with two or more). @since 3.1.0
            'departments' => Departments::for_widget(),
            // Visitors may send images and PDFs (3.1); limits are checked again on the server.
            'uploads'  => Attachments::visitors_enabled() ? ['max' => Attachments::max_bytes(), 'accept' => Attachments::accept()] : false,
            'i18n'     => [
                'open'         => __('Open chat', 'better-chat-support'),
                'close'        => __('Close chat', 'better-chat-support'),
                'online'       => __('We reply in a few minutes', 'better-chat-support'),
                'away'         => __("We're away right now. Leave a message and we'll email you.", 'better-chat-support'),
                'name'         => __('Your name', 'better-chat-support'),
                'email'        => __('Your email', 'better-chat-support'),
                'message'      => __('Type your message…', 'better-chat-support'),
                'start'        => __('Start chat', 'better-chat-support'),
                'send'         => __('Send', 'better-chat-support'),
                'orChannels'   => __('Or message us on', 'better-chat-support'),
                'you'          => __('You', 'better-chat-support'),
                'errorGeneric' => __("Couldn't send. Check your connection and try again.", 'better-chat-support'),
                'errorRate'    => __('Please wait a moment before sending more messages.', 'better-chat-support'),
                'errorEmail'   => __('Please enter a valid email address.', 'better-chat-support'),
                'required'     => __('Please fill in this field.', 'better-chat-support'),
                'consentNeed'  => __('Please accept to continue.', 'better-chat-support'),
                'newChat'      => __('Start a new conversation', 'better-chat-support'),
                'resolved'     => __('This conversation was closed. Write again to reopen it.', 'better-chat-support'),
                'unread'       => __('unread', 'better-chat-support'),
                'rateAsk'      => __('How was this chat?', 'better-chat-support'),
                'rateGood'     => __('Good', 'better-chat-support'),
                'rateBad'      => __('Bad', 'better-chat-support'),
                'rateComment'  => __('Anything to add? (optional)', 'better-chat-support'),
                'rateSend'     => __('Send', 'better-chat-support'),
                'rateSkip'     => __('Skip', 'better-chat-support'),
                'rateThanks'   => __('Thanks for your feedback!', 'better-chat-support'),
                'transcript'      => __('Email me this chat', 'better-chat-support'),
                'transcriptWhere' => __('Your email', 'better-chat-support'),
                'transcriptSend'  => __('Send me a copy', 'better-chat-support'),
                'transcriptSent'  => __('Sent! Check your inbox.', 'better-chat-support'),
                'attach'          => __('Send a file', 'better-chat-support'),
                'fileTooBig'      => __('That file is too big.', 'better-chat-support'),
                'fileType'        => __('Only images (JPG, PNG, GIF, WebP) and PDF files can be sent.', 'better-chat-support'),
                'download'        => __('Download', 'better-chat-support'),
                'department'      => __('Department', 'better-chat-support'),
                'departmentPick'  => __('Choose…', 'better-chat-support'),
            ],
        ];

        /**
         * Filter the live chat widget config.
         *
         * @param array $config  Widget config (JSON-encoded into the page).
         * @param array $chat   Live chat settings (Settings::get()).
         */
        return (array) apply_filters('better_chat_support_widget_config', $config, $chat);
    }
}
