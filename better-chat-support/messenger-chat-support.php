<?php
/*
 *  Plugin Name:    Better Chat Support – Live Chat, Inbox & Messenger
 *  Plugin URI:     https://betterchatsupport.com/
 *  Description:    Free live chat for WordPress: visitors chat on your site and you reply from an inbox in wp-admin. Messenger, WhatsApp and Telegram buttons included.
 *  Author:         ThemeAtelier
 *  Author URI:     http://themeatelier.net/
 *  Requires at least: 6.2
 *  Requires PHP:   7.4
 *  License:        GPLv2 or later
 *  License URI:    https://www.gnu.org/licenses/gpl-2.0.html
 *  Version:        3.1.1
 * Text Domain:     better-chat-support
 * Domain Path:     /languages
 */

// Block Direct access

use ThemeAtelier\BetterChatSupport\Includes\BetterChatSupport;

if (!defined('ABSPATH')) {
    die;
}
require_once __DIR__ . '/vendor/autoload.php';

if (!defined('BETTER_CHAT_SUPPORT_VERSION')) {
    define('BETTER_CHAT_SUPPORT_VERSION', '3.1.1');
}
if (!defined('BETTER_CHAT_SUPPORT_DIRNAME')) {
    define('BETTER_CHAT_SUPPORT_DIRNAME', dirname(__FILE__));
}
if (!defined('BETTER_CHAT_SUPPORT_DIR_PATH')) {
    define('BETTER_CHAT_SUPPORT_DIR_PATH', plugin_dir_path(__FILE__));
}
if (!defined('BETTER_CHAT_SUPPORT_BASENAME')) {
    define('BETTER_CHAT_SUPPORT_BASENAME', plugin_basename(__FILE__));
}
if (!defined('BETTER_CHAT_SUPPORT_DIR_URL')) {
    define('BETTER_CHAT_SUPPORT_DIR_URL', plugin_dir_url(__FILE__));
}

if (!defined('BETTER_CHAT_SUPPORT_DEMO_URL')) {
    define('BETTER_CHAT_SUPPORT_DEMO_URL', 'https://betterchatsupport.com/');
}
if (!defined('BETTER_CHAT_SUPPORT_DOCS_URL')) {
    define('BETTER_CHAT_SUPPORT_DOCS_URL', 'https://betterchatsupport.com/docs/');
}

// Analytics tables and background jobs. Free and Pro share them.
register_activation_hook(__FILE__, ['ThemeAtelier\\BetterChatSupport\\Admin\\Analytics', 'activate']);
register_deactivation_hook(__FILE__, ['ThemeAtelier\\BetterChatSupport\\Admin\\Analytics', 'deactivate']);

// Live chat tables and the agent capability.
register_activation_hook(__FILE__, ['ThemeAtelier\\BetterChatSupport\\Chat\\Chat', 'activate']);

/**
 * Pro 2.x is a full copy of this plugin and runs on its own. While a 2.x Pro
 * is active, stay off so visitors don't get two widgets. Pro 3.0+ is an
 * add-on that needs this plugin running.
 */
function better_chat_support_legacy_pro_active(): bool
{
    return defined('BETTER_CHAT_SUPPORT_PRO_VERSION') && version_compare(BETTER_CHAT_SUPPORT_PRO_VERSION, '3.0.0-dev', '<');
}

/**
 * Whether a licensed Pro add-on is running. Only used to unlock settings in
 * the admin UI; Pro features themselves live in the Pro plugin.
 */
function better_chat_support_is_pro(): bool
{
    return (bool) apply_filters('better_chat_support_is_pro', false);
}

function better_chat_support()
{
    if (better_chat_support_legacy_pro_active()) {
        add_action('admin_notices', 'better_chat_support_legacy_pro_notice');
        return;
    }

    // Launch the plugin.
    $better_chat_support = new BetterChatSupport();
    $better_chat_support->run();
    \ThemeAtelier\BetterChatSupport\Chat\Chat::init();

    /**
     * Fires once the free plugin is running. Pro and other add-ons hook here.
     *
     * @param BetterChatSupport $better_chat_support Main plugin instance.
     */
    do_action('better_chat_support_loaded', $better_chat_support);
}

function better_chat_support_legacy_pro_notice()
{
    if (! current_user_can('activate_plugins')) {
        return;
    }
    printf(
        '<div class="notice notice-warning"><p>%s</p></div>',
        esc_html__('Better Chat Support 3.0 needs Better Chat Support Pro 3.0 or later. Your current Pro version keeps working on its own; update Pro to get live chat and the inbox.', 'better-chat-support')
    );
}

// Boot after every plugin file is loaded, so the Pro version is known.
add_action('plugins_loaded', 'better_chat_support', 5);

add_action('plugins_loaded', function () {
    if (better_chat_support_legacy_pro_active()) {
        return;
    }
    // Register block
    function create_block_better_chat_support_init() // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- Existing public name; renaming would break code that references it.
    {
        register_block_type_from_metadata(BETTER_CHAT_SUPPORT_DIR_PATH . 'src/Frontend/blocks/');
    }
    add_action('init', 'create_block_better_chat_support_init');

    // Register block category
    function better_chat_support_plugin_block_categories($categories)
    {
        return array_merge(
            $categories,
            [
                [
                    'slug'  => 'better-chat-support-block',
                    'title' => __('Better Chat Support block', 'better-chat-support'),
                ],
            ]
        );
    }
    add_action('block_categories_all', 'better_chat_support_plugin_block_categories', 10, 2);
}, 5);

/**
 * Remove what the former Appsero usage-tracking SDK stored (the SDK was removed).
 *
 * Runs only while something is left, so it is a no-op once the site is clean.
 *
 * @return void
 */
function better_chat_support_remove_appsero_data() // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- Uses the plugin's established prefix.
{
    $prefix  = 'better-chat-support';
    $hook    = $prefix . '_tracker_send_event';
    $options = array('_allow_tracking', '_tracking_notice', '_tracking_last_send', '_tracking_skipped', '_tracker_data');
    $found   = (bool) wp_next_scheduled($hook);
    foreach ($options as $suffix) {
        if (false !== get_option($prefix . $suffix)) {
            $found = true;
            delete_option($prefix . $suffix);
        }
    }
    if ($found) {
        wp_clear_scheduled_hook($hook);
    }
}
add_action('plugins_loaded', 'better_chat_support_remove_appsero_data');
