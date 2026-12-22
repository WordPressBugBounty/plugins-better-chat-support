<?php

/**
 * Clears full-page caches after the chat settings change.
 *
 * The widget's settings are printed into every page, so a cached page keeps
 * showing the old ones (for example no paperclip after turning file sharing
 * on) until the cache is cleared. Each call below is that plugin's own public
 * "clear everything" API; a hook nobody listens to does nothing.
 *
 * @package better-chat-support
 * @since   3.1.0
 */

namespace ThemeAtelier\BetterChatSupport\Chat;

if (! defined('ABSPATH')) {
    exit;
}

class PageCache
{
    public static function clear(): void
    {
        /**
         * Whether to clear page caches after the chat settings change.
         *
         * @since 3.1.0
         *
         * @param bool $clear Default true.
         */
        if (! apply_filters('better_chat_support_clear_page_cache', true)) {
            return;
        }

        // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Other plugins' public "clear cache" hooks.
        do_action('breeze_clear_all_cache');                  // Breeze (also Varnish and minified files).
        do_action('litespeed_purge_all', 'Better Chat Support'); // LiteSpeed Cache.
        do_action('wpfc_clear_all_cache');                    // WP Fastest Cache (pages, not minified files).
        do_action('cache_enabler_clear_complete_cache');      // Cache Enabler.
        do_action('wphb_clear_page_cache');                   // Hummingbird.
        do_action('rt_nginx_helper_purge_all');               // Nginx Helper.
        // phpcs:enable

        if (function_exists('rocket_clean_domain')) {
            rocket_clean_domain();                            // WP Rocket.
        }
        if (function_exists('w3tc_flush_all')) {
            w3tc_flush_all();                                 // W3 Total Cache.
        }
        if (function_exists('wp_cache_clear_cache')) {
            wp_cache_clear_cache();                           // WP Super Cache.
        }
        if (function_exists('sg_cachepress_purge_everything')) {
            sg_cachepress_purge_everything();                 // SiteGround Speed Optimizer.
        } elseif (function_exists('sg_cachepress_purge_cache')) {
            sg_cachepress_purge_cache();
        }

        /**
         * Fires after Better Chat Support asked page caches to clear, so a
         * host or cache plugin not listed here can clear its own.
         *
         * @since 3.1.0
         */
        do_action('better_chat_support_page_cache_cleared');
    }
}
