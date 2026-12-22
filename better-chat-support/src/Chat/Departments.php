<?php

/**
 * Departments: visitors pick one before chatting, each has its own agents
 * and notification addresses, and agents can filter the Inbox to theirs.
 *
 * Stored in the live chat settings as
 * [{id, name, agents: int[], email: "a@b.c, d@e.f"}]. Ids never change, so
 * conversations keep pointing at the right department after a rename.
 *
 * @package better-chat-support
 * @since   3.1.0
 */

namespace ThemeAtelier\BetterChatSupport\Chat;

if (! defined('ABSPATH')) {
    exit;
}

class Departments
{
    const MAX = 20;

    /**
     * Chats in departments that no longer exist go back to "no department",
     * so they show up under "My departments" and "No department" again.
     *
     * @param int[] $keep Ids that still exist.
     */
    public static function release_missing(array $keep): int
    {
        global $wpdb;
        $table = Schema::table('conversations');
        $keep  = array_values(array_filter(array_map('intval', $keep)));
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Our own table; every value is a placeholder.
        if (! $keep) {
            return (int) $wpdb->query($wpdb->prepare('UPDATE %i SET department_id = NULL WHERE department_id IS NOT NULL', $table));
        }
        $sql = 'UPDATE %i SET department_id = NULL WHERE department_id IS NOT NULL AND department_id NOT IN (' . implode(',', array_fill(0, count($keep), '%d')) . ')';
        return (int) $wpdb->query($wpdb->prepare($sql, array_merge([$table], $keep)));
        // phpcs:enable
    }

    /** @return array[] */
    public static function all(): array
    {
        $list = Settings::get()['departments'] ?? [];
        return is_array($list) ? array_values($list) : [];
    }

    public static function get(int $id): ?array
    {
        foreach (self::all() as $d) {
            if ((int) $d['id'] === $id) {
                return $d;
            }
        }
        return null;
    }

    /** Ids of the departments a user belongs to. @return int[] */
    public static function of_user(int $user_id): array
    {
        $ids = [];
        foreach (self::all() as $d) {
            if (in_array($user_id, array_map('intval', (array) $d['agents']), true)) {
                $ids[] = (int) $d['id'];
            }
        }
        return $ids;
    }

    /** What the widget needs: ids and names, only when there is a choice to make. */
    public static function for_widget(): array
    {
        $all = self::all();
        if (count($all) < 2) {
            return [];
        }
        return array_map(function ($d) {
            return ['id' => (int) $d['id'], 'name' => (string) $d['name']];
        }, $all);
    }

    /**
     * Department for a new chat: the one asked for if it exists, the only
     * one when there is just one, otherwise none.
     */
    public static function resolve($requested): ?int
    {
        $all = self::all();
        $id  = (int) $requested;
        if ($id > 0 && self::get($id)) {
            return $id;
        }
        return 1 === count($all) ? (int) $all[0]['id'] : null;
    }

    /** Notification addresses for a department: its agents and its extra emails. @return string[] */
    public static function emails(int $id): array
    {
        $d = self::get($id);
        if (! $d) {
            return [];
        }
        $emails = [];
        foreach ((array) $d['agents'] as $uid) {
            $user = get_userdata((int) $uid);
            if ($user && user_can($user, Capabilities::MANAGE_CHATS)) {
                $emails[] = $user->user_email;
            }
        }
        foreach (preg_split('/\s*,\s*/', (string) $d['email'], -1, PREG_SPLIT_NO_EMPTY) as $extra) {
            $emails[] = $extra;
        }
        return array_values(array_unique(array_filter($emails, 'is_email')));
    }

    /**
     * Validate the list from the settings screen. An id is kept only if that
     * department exists now; anything else is new and takes the next id from
     * a counter that never goes down, so a deleted department's id is never
     * given to another one.
     *
     * @param array $current The departments saved now.
     * @param int   $next    Next free id; updated.
     */
    public static function clean($in, array $current = [], int &$next = 1): array
    {
        $existing = array_map('intval', array_column($current, 'id'));
        $next     = max($next, $existing ? max($existing) + 1 : 1);
        if (! is_array($in)) {
            return [];
        }
        $out  = [];
        $used = [];
        foreach (array_slice(array_values($in), 0, self::MAX) as $d) {
            if (! is_array($d)) {
                continue;
            }
            $name = mb_substr(trim(sanitize_text_field((string) ($d['name'] ?? ''))), 0, 60);
            if ('' === $name) {
                continue;
            }
            $id = (int) ($d['id'] ?? 0);
            if (! in_array($id, $existing, true) || isset($used[$id])) {
                $id = $next++; // New department (or an unknown or duplicate id).
            }
            $used[$id] = true;
            $agents    = array_values(array_unique(array_filter(array_map('intval', (array) ($d['agents'] ?? [])), function ($uid) {
                return $uid > 0 && user_can($uid, Capabilities::MANAGE_CHATS);
            })));
            $emails = array_filter(array_map('sanitize_email', preg_split('/[\s,;]+/', (string) ($d['email'] ?? ''))), 'is_email');
            $out[]  = [
                'id'     => $id,
                'name'   => $name,
                'agents' => array_slice($agents, 0, 100),
                'email'  => implode(', ', array_slice(array_unique($emails), 0, 10)),
            ];
        }
        return $out;
    }
}
