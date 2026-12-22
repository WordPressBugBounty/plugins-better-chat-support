<?php

/**
 * Blocked visitors: an agent blocks a chat in the Inbox and that visitor
 * can no longer start new chats.
 *
 * A block covers the contact's email and the visitor's IP address, both
 * stored as salted hashes, so the list holds no readable email or IP. The IP
 * is the connection's own address; a proxy header is only believed when the
 * connection comes from Cloudflare or a local proxy, so a visitor can't get
 * round a block by sending a made-up header. IP blocks expire after 7 days
 * (shared addresses: mobile networks, offices); email blocks stay until lifted.
 * Unblocking lifts the block for that visitor, whichever chat it was made from.
 *
 * @package better-chat-support
 * @since   3.1.0
 */

namespace ThemeAtelier\BetterChatSupport\Chat;

if (! defined('ABSPATH')) {
    exit;
}

class Blocklist
{
    const OPTION = 'bcs_chat_blocked';
    /** Oldest blocks are dropped past this many. */
    const MAX = 1000;

    /** Cloudflare's published ranges (cloudflare.com/ips), checked 2026-12-22. */
    const CLOUDFLARE = [
        '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18',
        '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17',
        '162.158.0.0/15', '104.16.0.0/13', '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
        '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32',
    ];

    /**
     * The visitor's IP, from data a visitor can't fake.
     *
     * @since 3.1.0
     */
    public static function client_ip(): string
    {
        $remote = isset($_SERVER['REMOTE_ADDR']) ? trim(sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR']))) : '';
        $ip     = $remote;
        $local  = '' !== $remote && false === filter_var($remote, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
        if ($local || self::in_ranges($remote, self::CLOUDFLARE)) {
            // A trusted proxy: use the address it reports. In X-Forwarded-For the
            // last entry is the one the proxy added; earlier ones come from the client.
            $forwarded = '';
            foreach (['HTTP_CF_CONNECTING_IP', 'HTTP_X_REAL_IP', 'HTTP_X_FORWARDED_FOR'] as $h) {
                if (! empty($_SERVER[$h])) {
                    $parts     = array_map('trim', explode(',', sanitize_text_field(wp_unslash($_SERVER[$h]))));
                    $forwarded = (string) end($parts);
                    break;
                }
            }
            if (filter_var($forwarded, FILTER_VALIDATE_IP)) {
                $ip = $forwarded;
            }
        }
        /**
         * Filter the visitor IP used for blocking (e.g. behind another CDN).
         *
         * @param string $ip
         * @since 3.1.0
         */
        return (string) apply_filters('better_chat_support_client_ip', $ip);
    }

    private static function in_ranges(string $ip, array $ranges): bool
    {
        $bin = @inet_pton($ip); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Invalid input is a normal "no".
        if (false === $bin) {
            return false;
        }
        foreach ($ranges as $range) {
            [$net, $bits] = explode('/', $range);
            $nbin         = inet_pton($net);
            if (strlen($nbin) !== strlen($bin)) {
                continue;
            }
            $bytes = intdiv((int) $bits, 8);
            $rest  = (int) $bits % 8;
            if (substr($bin, 0, $bytes) !== substr($nbin, 0, $bytes)) {
                continue;
            }
            if (0 === $rest || ((ord($bin[$bytes]) ^ ord($nbin[$bytes])) & (0xFF << (8 - $rest)) & 0xFF) === 0) {
                return true;
            }
        }
        return false;
    }

    /** How long an IP block lasts, in seconds (email blocks don't expire). */
    public static function ip_ttl(): int
    {
        return max(HOUR_IN_SECONDS, (int) apply_filters('better_chat_support_ip_block_days', 7) * DAY_IN_SECONDS);
    }

    /** @return array<string, array{c: int, t: int}> hash => [conversation id, time]; expired IP blocks left out. */
    private static function all(): array
    {
        $list = get_option(self::OPTION, []);
        if (! is_array($list)) {
            return [];
        }
        $cutoff = time() - self::ip_ttl();
        return array_filter($list, function ($entry, $key) use ($cutoff) {
            return 0 !== strpos((string) $key, 'c:') || (int) ($entry['t'] ?? 0) >= $cutoff;
        }, ARRAY_FILTER_USE_BOTH);
    }

    private static function hash(string $kind, string $value): string
    {
        return $kind . ':' . substr(hash_hmac('sha256', $value, wp_salt('nonce')), 0, 32);
    }

    public static function email_hash(string $email): string
    {
        return self::hash('e', strtolower(trim($email)));
    }

    public static function client_hash(string $client): string
    {
        return self::hash('c', $client);
    }

    /** Hashes a conversation would be blocked by. @return string[] */
    public static function keys_for(array $conversation): array
    {
        $contact = Store::get_contact((int) $conversation['contact_id']);
        $keys    = [];
        if ($contact && '' !== (string) $contact['email']) {
            $keys[] = self::email_hash((string) $contact['email']);
        }
        $meta = $contact ? json_decode((string) $contact['meta'], true) : null;
        if (! empty($meta['client']) && 0 === strpos((string) $meta['client'], 'c:')) {
            $keys[] = (string) $meta['client']; // Stored already hashed.
        }
        return $keys;
    }

    /** Block a conversation's visitor and move the chat to spam. */
    public static function block(array $conversation): bool
    {
        $keys = self::keys_for($conversation);
        if (! $keys) {
            return false;
        }
        $list = self::all();
        foreach ($keys as $key) {
            unset($list[$key]); // Re-added at the end: newest last.
            $list[$key] = ['c' => (int) $conversation['id'], 't' => time()];
        }
        if (count($list) > self::MAX) {
            $list = array_slice($list, -self::MAX, null, true);
        }
        update_option(self::OPTION, $list, false);
        if ('spam' !== $conversation['status']) {
            Store::update_conversation((int) $conversation['id'], ['status' => 'spam']);
        }
        /**
         * Fires when an agent blocks a visitor.
         *
         * @param array $conversation The conversation the block was made from.
         * @since 3.1.0
         */
        do_action('better_chat_support_visitor_blocked', $conversation);
        return true;
    }

    /** Lift the block made from a conversation (its status is left alone). */
    public static function unblock(array $conversation): void
    {
        $list = self::all();
        foreach (self::keys_for($conversation) as $key) {
            unset($list[$key]);
        }
        update_option(self::OPTION, $list, false);
    }

    public static function is_conversation_blocked(array $conversation): bool
    {
        $list = self::all();
        foreach (self::keys_for($conversation) as $key) {
            if (isset($list[$key])) {
                return true;
            }
        }
        return false;
    }

    /** Is a new chat from this email (may be empty) and client blocked? */
    public static function is_blocked(string $email, string $client): bool
    {
        $list = self::all();
        if (! $list) {
            return false;
        }
        if ('' !== trim($email) && isset($list[self::email_hash($email)])) {
            return true;
        }
        return '' !== $client && isset($list[self::client_hash($client)]);
    }

    public static function count(): int
    {
        return count(self::all());
    }
}
