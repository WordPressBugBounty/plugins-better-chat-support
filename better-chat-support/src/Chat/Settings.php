<?php

/**
 * Live chat settings, kept in their own option (`bcs_chat_settings`) so the
 * classic settings screens, which save whole options, can never overwrite them.
 *
 * @package better-chat-support
 * @since   3.0.0
 */

namespace ThemeAtelier\BetterChatSupport\Chat;

use WP_REST_Request;
use WP_REST_Response;

if (! defined('ABSPATH')) {
    exit;
}

class Settings
{
    const OPTION = 'bcs_chat_settings';
    const ASK    = ['off', 'optional', 'required'];

    /** Version of the stored layout; 2 = the chat has its own look, hours and visibility. */
    const SCHEMA = 2;

    /** Content types the visibility rules can target, and their rule keys. */
    const RULE_TYPES = ['theme_page', 'page', 'posts', 'product', 'category', 'tags', 'product_category', 'product_tags'];

    /** The Messenger page's default agent message, which is not a live chat greeting. */
    const OLD_DEFAULT_MESSAGE = 'Hello, Welcome to the site. Please click below button for chatting me through messenger.';

    public static function defaults(): array
    {
        return [
            'enabled'      => false,
            'title'        => '',   // Empty: the site name.
            'subtitle'     => '',
            'avatar'       => '',   // Image URL. Empty: the title's first letter.
            'greeting'     => '',   // Empty: a default greeting.
            'ask_name'     => 'optional',
            'ask_email'    => 'optional',
            'consent_text' => '',
            'messenger'    => '',   // Facebook page username or ID.
            'whatsapp'     => '',   // Phone number in international format.
            'telegram'     => '',   // Username without @.
            'notify_agents'  => 'all',  // all | assignee (all when unassigned) | off
            'notify_extra'   => '',     // Extra addresses, comma-separated.
            'notify_delay'   => 2,      // Minutes to wait for someone to read before emailing.
            'email_visitors' => true,   // Email unread replies to visitors who left an address.
            'uploads'        => false,  // Let visitors send images and PDFs. @since 3.1.0
            'ask_rating'     => true,   // Ask "How was this chat?" when a chat is resolved. @since 3.1.0
            'transcript_on_resolve' => false, // Email visitors a transcript when their chat is resolved. @since 3.1.0
            'departments'  => [],       // [{id, name, agents, email}], see Departments. @since 3.1.0
            'department_next_id' => 1,  // Never goes down, so ids are never reused. @since 3.1.0
            'color'        => '#0084ff',
            'color2'       => '#0066ff',
            'position'     => 'right',  // right | left
            'offset_x'     => 24,       // px from the side
            'offset_y'     => 24,       // px from the bottom
            'timezone'     => '',       // Empty: the site's time zone.
            'hours'        => [],       // Same shape as the Messenger page: availablity-<day> => {from, to}.
            'device'       => 'everywhere', // everywhere | desktop | tablet | mobile
            'rules'        => [],       // Visibility rules, read by Helpers::should_display_element().
        ];
    }

    public static function get(): array
    {
        $saved = get_option(self::OPTION, []);
        $saved = is_array($saved) ? $saved : [];
        if ((int) ($saved['schema'] ?? 0) < self::SCHEMA) {
            $saved = self::copy_from_messenger($saved);
            update_option(self::OPTION, $saved, true);
        }
        return array_merge(self::defaults(), array_intersect_key($saved, self::defaults()));
    }

    /**
     * Once, when 3.0 first runs: the chat used to borrow its colours,
     * position, agent, hours and visibility from the Messenger page. Copy
     * those values so the chat looks and behaves the same, after which the
     * two pages are independent. Values already set here are kept.
     */
    private static function copy_from_messenger(array $saved): array
    {
        $o = get_option('mcs-opt', []);
        $o = is_array($o) ? $o : [];
        $saved['schema'] = self::SCHEMA;
        if (! $o) {
            return $saved; // Fresh install: defaults.
        }
        $pick = static function ($key, $value) use (&$saved) {
            if (! isset($saved[$key]) || '' === $saved[$key] || [] === $saved[$key]) {
                $saved[$key] = $value;
            }
        };

        $colors = isset($o['color_settings']) && is_array($o['color_settings']) ? $o['color_settings'] : [];
        if ($c = sanitize_hex_color($colors['primary'] ?? '')) {
            $pick('color', $c);
        }
        if ($c = sanitize_hex_color($colors['secondary'] ?? '')) {
            $pick('color2', $c);
        }
        $position = (string) ($o['bubble-position'] ?? 'bottom_right');
        $left     = in_array($position, ['bottom_left', 'left_middle'], true);
        $saved['position'] = $left ? 'left' : 'right';
        if ('bottom_left' === $position || 'bottom_right' === $position) {
            $off = 'bottom_left' === $position ? ($o['left_bottom'] ?? []) : ($o['right_bottom'] ?? []);
            if (isset($off[$left ? 'left' : 'right']) && '' !== $off[$left ? 'left' : 'right']) {
                $saved['offset_x'] = max(0, min(200, (int) $off[$left ? 'left' : 'right']));
            }
            if (isset($off['bottom']) && '' !== $off['bottom']) {
                $saved['offset_y'] = max(0, min(200, (int) $off['bottom']));
            }
        }

        $pick('title', mb_substr(wp_strip_all_tags((string) ($o['agent-name'] ?? '')), 0, 100));
        $pick('subtitle', mb_substr(wp_strip_all_tags((string) ($o['agent-subtitle'] ?? '')), 0, 100));
        $pick('avatar', esc_url_raw((string) ($o['agent-photo']['url'] ?? '')));
        $message = trim((string) ($o['agent-message'] ?? ''));
        if ('' !== $message && self::OLD_DEFAULT_MESSAGE !== $message) {
            $pick('greeting', mb_substr(wp_strip_all_tags($message), 0, 500));
        }
        $pick('messenger', mb_substr(sanitize_text_field((string) ($o['opt-fbid'] ?? '')), 0, 100));
        $pick('timezone', (string) ($o['select-timezone'] ?? ''));
        if (! empty($o['opt-availablity']) && is_array($o['opt-availablity'])) {
            $pick('hours', self::clean_hours($o['opt-availablity']));
        }
        if (in_array($o['bubble-visibility'] ?? '', ['everywhere', 'desktop', 'tablet', 'mobile'], true)) {
            $saved['device'] = $o['bubble-visibility'];
        }
        $pick('rules', self::clean_rules(self::flat_rules($o)));
        return $saved;
    }

    /** Visibility rules from the Messenger page, in the flat form (older installs nest them per type). */
    private static function flat_rules(array $o): array
    {
        $out = ['visibility' => is_array($o['visibility'] ?? null) ? $o['visibility'] : []];
        foreach (self::RULE_TYPES as $t) {
            $group = is_array($o['visibility_by_' . $t] ?? null) ? $o['visibility_by_' . $t] : [];
            foreach ([$t . '_target', $t . '_all', $t] as $k) {
                if (isset($o[$k])) {
                    $out[$k] = $o[$k];
                } elseif (isset($group[$k])) {
                    $out[$k] = $group[$k];
                }
            }
        }
        return $out;
    }

    private static function clean_rules($in): array
    {
        $in  = is_array($in) ? $in : [];
        $out = ['visibility' => array_values(array_intersect(self::RULE_TYPES, (array) ($in['visibility'] ?? [])))];
        foreach (self::RULE_TYPES as $t) {
            $out[$t . '_target'] = 'exclude' === ($in[$t . '_target'] ?? '') ? 'exclude' : 'include';
            $out[$t . '_all']    = rest_sanitize_boolean($in[$t . '_all'] ?? false);
            $list                = is_array($in[$t] ?? null) ? $in[$t] : [];
            // Theme pages are named (post_page, 404_page, search_page); the rest are IDs.
            $out[$t] = array_values(array_slice('theme_page' === $t
                ? array_intersect(['post_page', '404_page', 'search_page'], $list)
                : array_filter(array_map('absint', $list)), 0, 500));
        }
        return $out;
    }

    private static function clean_hours($in): array
    {
        $out = [];
        foreach (['sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday'] as $d) {
            $day = is_array($in['availablity-' . $d] ?? null) ? $in['availablity-' . $d] : [];
            $from = (string) ($day['from'] ?? '');
            $to   = (string) ($day['to'] ?? '');
            if (preg_match('/^\d{2}:\d{2}$/', $from) && preg_match('/^\d{2}:\d{2}$/', $to)) {
                $out['availablity-' . $d] = ['from' => $from, 'to' => $to];
            }
        }
        return $out;
    }

    /**
     * The page username or numeric ID from whatever people paste: "@page",
     * "m.me/page", "https://www.facebook.com/page/?ref=x" or
     * "facebook.com/profile.php?id=123". Buttons add "https://m.me/" to it.
     *
     * @since 3.1.2
     */
    public static function facebook_id(string $value): string
    {
        $v = trim($value);
        if (preg_match('~^(?:https?://)?(?:[a-z0-9-]+\.)*(?:m\.me|facebook\.com|fb\.com|messenger\.com)/(.*)$~i', $v, $m)) {
            if (preg_match('~^profile\.php\?(?:.*&)?id=(\d+)~i', $m[1], $id)) {
                return $id[1];
            }
            $path = (string) preg_replace('~[?#].*$~', '', $m[1]);
            $path = (string) preg_replace('~^(?:t|messages/t)/~i', '', $path); // messenger.com/t/page
            $path = trim($path, '/');
            // facebook.com/pages/Name/123, /people/Name/123 and /p/Name-123 end with the ID.
            if (preg_match('~^(?:pages|people|p)/.*?(\d{5,})$~i', $path, $id)) {
                return $id[1];
            }
            $v = explode('/', $path)[0];
        }
        return ltrim($v, '@');
    }

    /** Validate a (partial) payload against the known keys. Unknown keys are dropped. */
    public static function sanitize(array $in): array
    {
        $out = self::get();
        if (array_key_exists('enabled', $in)) {
            $out['enabled'] = rest_sanitize_boolean($in['enabled']);
        }
        foreach (['ask_name', 'ask_email'] as $k) {
            if (isset($in[$k]) && in_array($in[$k], self::ASK, true)) {
                $out[$k] = $in[$k];
            }
        }
        foreach (['title' => 100, 'subtitle' => 100, 'messenger' => 100] as $k => $max) {
            if (isset($in[$k])) {
                $out[$k] = mb_substr(sanitize_text_field((string) $in[$k]), 0, $max);
            }
        }
        if (isset($in['messenger'])) {
            $out['messenger'] = self::facebook_id($out['messenger']);
        }
        foreach (['greeting' => 500, 'consent_text' => 500] as $k => $max) {
            if (isset($in[$k])) {
                $out[$k] = mb_substr(sanitize_textarea_field((string) $in[$k]), 0, $max);
            }
        }
        if (isset($in['notify_agents']) && in_array($in['notify_agents'], ['all', 'assignee', 'off'], true)) {
            $out['notify_agents'] = $in['notify_agents'];
        }
        if (isset($in['notify_extra'])) {
            $emails              = array_filter(array_map('sanitize_email', preg_split('/[\s,;]+/', (string) $in['notify_extra'])), 'is_email');
            $out['notify_extra'] = implode(', ', array_slice(array_unique($emails), 0, 10));
        }
        if (isset($in['notify_delay'])) {
            $out['notify_delay'] = max(0, min(60, (int) $in['notify_delay']));
        }
        foreach (['email_visitors', 'ask_rating', 'transcript_on_resolve', 'uploads'] as $k) {
            if (array_key_exists($k, $in)) {
                $out[$k] = rest_sanitize_boolean($in[$k]);
            }
        }
        if (isset($in['whatsapp'])) {
            $out['whatsapp'] = substr(preg_replace('/\D+/', '', (string) $in['whatsapp']), 0, 20);
        }
        if (isset($in['telegram'])) {
            $out['telegram'] = substr(preg_replace('/[^A-Za-z0-9_]/', '', ltrim((string) $in['telegram'], '@')), 0, 32);
        }
        if (isset($in['avatar'])) {
            $out['avatar'] = esc_url_raw((string) $in['avatar']);
        }
        foreach (['color', 'color2'] as $k) {
            if (isset($in[$k]) && ($c = sanitize_hex_color((string) $in[$k]))) {
                $out[$k] = $c;
            }
        }
        if (isset($in['position']) && in_array($in['position'], ['right', 'left'], true)) {
            $out['position'] = $in['position'];
        }
        foreach (['offset_x', 'offset_y'] as $k) {
            if (isset($in[$k])) {
                $out[$k] = max(0, min(200, (int) $in[$k]));
            }
        }
        if (isset($in['timezone'])) {
            $tz = (string) $in['timezone'];
            $out['timezone'] = ('' === $tz || in_array($tz, timezone_identifiers_list(), true)) ? $tz : $out['timezone'];
        }
        if (isset($in['hours'])) {
            $out['hours'] = self::clean_hours($in['hours']);
        }
        if (isset($in['device']) && in_array($in['device'], ['everywhere', 'desktop', 'tablet', 'mobile'], true)) {
            $out['device'] = $in['device'];
        }
        if (isset($in['rules'])) {
            $out['rules'] = self::clean_rules($in['rules']);
        }
        if (array_key_exists('departments', $in)) {
            $next                      = (int) $out['department_next_id'];
            $out['departments']        = Departments::clean($in['departments'], (array) $out['departments'], $next);
            $out['department_next_id'] = $next;
        }
        return $out;
    }

    public static function register_routes(): void
    {
        register_rest_route(Rest\PublicController::NS, '/chat-settings', [
            [
                'methods'             => 'GET',
                'callback'            => fn() => new WP_REST_Response(self::get()),
                'permission_callback' => fn() => current_user_can('manage_options'),
            ],
            [
                'methods'             => 'POST',
                'callback'            => function (WP_REST_Request $request) {
                    $body  = $request->get_json_params();
                    $clean  = self::sanitize(is_array($body) ? $body : []);
                    $before = self::get();
                    update_option(self::OPTION, $clean + ['schema' => self::SCHEMA], true);
                    if (is_array($body) && array_key_exists('departments', $body)) {
                        Departments::release_missing(array_column($clean['departments'], 'id'));
                    }
                    if (self::get() != $before) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseNotEqual -- Same settings in any key order count as unchanged.
                        PageCache::clear(); // @since 3.1.0: cached pages carry the widget's settings.
                    }
                    return new WP_REST_Response($clean);
                },
                'permission_callback' => fn() => current_user_can('manage_options'),
            ],
        ]);
    }
}
