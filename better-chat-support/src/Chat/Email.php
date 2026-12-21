<?php

/**
 * Simple HTML email with inline styles (mail clients ignore <style> blocks).
 * Everything that came from a visitor or agent is escaped.
 *
 * @package better-chat-support
 * @since   3.0.0
 */

namespace ThemeAtelier\BetterChatSupport\Chat;

if (! defined('ABSPATH')) {
    exit;
}

class Email
{
    /**
     * @param array $args heading, messages[{name, body, time}], details[] (plain lines),
     *                    button [label, url], footer.
     */
    public static function render(array $args): string
    {
        $color = sanitize_hex_color(Settings::get()['color']) ?: '#0084ff';
        $font = "font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;";

        $rows = '';
        foreach ($args['messages'] ?? [] as $m) {
            $who   = $m['name'] ? '<div style="font-size:12px;color:#6b7280;margin:0 0 4px">' . esc_html($m['name']) . '</div>' : '';
            $body  = nl2br(esc_html($m['body']));
            $rows .= '<tr><td style="padding:0 0 12px">' . $who
                . '<div style="background:#f3f4f6;border-radius:12px;padding:10px 14px;font-size:15px;line-height:1.5;color:#111827;word-break:break-word">' . $body . '</div></td></tr>';
        }

        $details = '';
        foreach ($args['details'] ?? [] as $line) {
            $details .= '<div style="font-size:13px;color:#6b7280;margin:2px 0">' . esc_html($line) . '</div>';
        }

        $button = '';
        if (! empty($args['button'])) {
            [$label, $url] = $args['button'];
            $button = '<tr><td style="padding:8px 0 4px"><a href="' . esc_url($url) . '" style="display:inline-block;background:' . esc_attr($color)
                . ';color:#ffffff;text-decoration:none;font-weight:600;font-size:15px;padding:12px 22px;border-radius:8px">' . esc_html($label) . '</a></td></tr>';
        }

        return '<!doctype html><html><body style="margin:0;padding:24px 12px;background:#f9fafb;' . $font . '">'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;margin:0 auto;background:#ffffff;border-radius:12px;border:1px solid #e5e7eb">'
            . '<tr><td style="padding:24px 24px 8px"><h1 style="margin:0 0 6px;font-size:18px;color:#111827;' . $font . '">' . esc_html($args['heading'] ?? '') . '</h1>' . $details . '</td></tr>'
            . '<tr><td style="padding:12px 24px 8px"><table role="presentation" width="100%" cellpadding="0" cellspacing="0">' . $rows . $button . '</table></td></tr>'
            . '<tr><td style="padding:12px 24px 20px;font-size:12px;color:#9ca3af;border-top:1px solid #f3f4f6">' . esc_html($args['footer'] ?? '') . '</td></tr>'
            . '</table></body></html>';
    }
}
