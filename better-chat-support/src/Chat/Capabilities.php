<?php

/**
 * The capability that lets a user read and answer chats in the inbox.
 *
 * Administrators get it on activation. Other roles can be added with the
 * `better_chat_support_agent_roles` filter (then reactivate, or call grant()).
 *
 * @package better-chat-support
 * @since   3.0.0
 */

namespace ThemeAtelier\BetterChatSupport\Chat;

if (! defined('ABSPATH')) {
    exit;
}

class Capabilities
{
    const MANAGE_CHATS   = 'manage_bcs_chats';
    const OPTION_VERSION = 'bcs_caps_version';
    const VERSION        = '1';

    /** @return string[] */
    public static function agent_roles(): array
    {
        return (array) apply_filters('better_chat_support_agent_roles', ['administrator']);
    }

    public static function grant(): void
    {
        foreach (self::agent_roles() as $role_name) {
            $role = get_role($role_name);
            if ($role && ! $role->has_cap(self::MANAGE_CHATS)) {
                $role->add_cap(self::MANAGE_CHATS);
            }
        }
        update_option(self::OPTION_VERSION, self::VERSION, true);
    }

    /** Grant once per version, for sites that updated without reactivating. */
    public static function maybe_grant(): void
    {
        if (get_option(self::OPTION_VERSION) !== self::VERSION) {
            self::grant();
        }
    }

    public static function revoke(): void
    {
        foreach (wp_roles()->role_objects as $role) {
            if ($role->has_cap(self::MANAGE_CHATS)) {
                $role->remove_cap(self::MANAGE_CHATS);
            }
        }
        delete_option(self::OPTION_VERSION);
    }

    public static function current_user_can_manage(): bool
    {
        return current_user_can(self::MANAGE_CHATS);
    }
}
