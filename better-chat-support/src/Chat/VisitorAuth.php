<?php

/**
 * Per-conversation visitor tokens.
 *
 * Page caching breaks WordPress nonces, so the visitor API uses a random
 * token given out when a conversation starts. Only its SHA-256 hash is
 * stored. The widget sends it back in the X-BCS-Token header.
 *
 * @package better-chat-support
 * @since   3.0.0
 */

namespace ThemeAtelier\BetterChatSupport\Chat;

if (! defined('ABSPATH')) {
    exit;
}

class VisitorAuth
{
    const HEADER = 'X-BCS-Token';

    public static function new_token(): string
    {
        return bin2hex(random_bytes(32));
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    /**
     * The key in "continue this chat" email links. Derived from the site's
     * secret salt and the conversation id, so nothing extra is stored and the
     * same link keeps working. Changing the salts invalidates old links.
     */
    public static function email_token(string $uuid): string
    {
        return hash_hmac('sha256', 'bcs-email|' . $uuid, wp_salt('auth'));
    }

    /** Constant-time check of a token (device token or email key) against a conversation row. */
    public static function verify(array $conversation, string $token): bool
    {
        if ('' === $token || ! preg_match('/^[a-f0-9]{64}$/', $token)) {
            return false;
        }
        if (! empty($conversation['token_hash']) && hash_equals((string) $conversation['token_hash'], self::hash($token))) {
            return true;
        }
        return ! empty($conversation['uuid']) && hash_equals(self::email_token((string) $conversation['uuid']), $token);
    }

    public static function token_from(\WP_REST_Request $request): string
    {
        return trim((string) $request->get_header(self::HEADER));
    }
}
