<?php

/**
 * Database tables for live chat: contacts, conversations and messages.
 *
 * Times are stored in UTC (DATETIME). Message ids only increase, so polling
 * for new messages is an indexed `conversation_id = ? AND id > ?` lookup.
 *
 * @package better-chat-support
 * @since   3.0.0
 */

namespace ThemeAtelier\BetterChatSupport\Chat;

use ThemeAtelier\BetterChatSupport\Admin\Analytics\Lock;

if (! defined('ABSPATH')) {
    exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The plugin's own tables; names are $wpdb->prefix plus a constant.
class Schema
{
    const DB_VERSION     = '3'; // 2: agent_notified_id, contact_notified_id. 3: tags
    const OPTION_VERSION = 'bcs_chat_db_version';

    /** Table name without the WordPress prefix => full name. */
    public static function table(string $name): string
    {
        global $wpdb;
        return $wpdb->prefix . 'bcs_' . $name;
    }

    /** @return string[] Full names of every chat table. */
    public static function tables(): array
    {
        return array_map([self::class, 'table'], ['contacts', 'conversations', 'messages']);
    }

    public static function is_current(): bool
    {
        return get_option(self::OPTION_VERSION) === self::DB_VERSION;
    }

    /** Create or update the tables if the stored version is older. Cheap when current. */
    public static function maybe_upgrade(): void
    {
        if (self::is_current() || ! Lock::acquire('chat_install', 120)) {
            return;
        }
        try {
            self::install();
        } finally {
            Lock::release('chat_install');
        }
    }

    private static function install(): void
    {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        foreach (self::sql($wpdb->get_charset_collate()) as $sql) {
            dbDelta($sql);
        }

        foreach (self::tables() as $table) {
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) !== $table) {
                // Leave the version unset so the next request tries again.
                return;
            }
        }
        // Autoloaded so the check above never costs a query.
        update_option(self::OPTION_VERSION, self::DB_VERSION, true);
    }

    /**
     * dbDelta-formatted CREATE TABLE statements (two spaces after PRIMARY KEY,
     * KEY not INDEX, one column per line).
     *
     * @return string[]
     */
    public static function sql(string $collate): array
    {
        $contacts      = self::table('contacts');
        $conversations = self::table('conversations');
        $messages      = self::table('messages');

        return [
            "CREATE TABLE {$contacts} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  uuid char(36) NOT NULL,
  wp_user_id bigint(20) unsigned DEFAULT NULL,
  name varchar(190) NOT NULL DEFAULT '',
  email varchar(190) NOT NULL DEFAULT '',
  phone varchar(50) NOT NULL DEFAULT '',
  country char(2) NOT NULL DEFAULT '',
  meta longtext NULL,
  first_seen datetime NOT NULL,
  last_seen datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY uuid (uuid),
  KEY email (email),
  KEY wp_user_id (wp_user_id)
) {$collate};",
            "CREATE TABLE {$conversations} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  uuid char(36) NOT NULL,
  contact_id bigint(20) unsigned NOT NULL,
  channel varchar(20) NOT NULL DEFAULT 'web',
  status varchar(20) NOT NULL DEFAULT 'open',
  assignee_id bigint(20) unsigned DEFAULT NULL,
  department_id bigint(20) unsigned DEFAULT NULL,
  token_hash char(64) NOT NULL DEFAULT '',
  handled_by varchar(10) NOT NULL DEFAULT 'human',
  source_url text NULL,
  subject varchar(190) NOT NULL DEFAULT '',
  preview varchar(190) NOT NULL DEFAULT '',
  last_message_id bigint(20) unsigned NOT NULL DEFAULT 0,
  last_message_at datetime DEFAULT NULL,
  unread_agent int(10) unsigned NOT NULL DEFAULT 0,
  unread_contact int(10) unsigned NOT NULL DEFAULT 0,
  rating tinyint(3) unsigned DEFAULT NULL,
  tags varchar(255) NOT NULL DEFAULT '',
  agent_notified_id bigint(20) unsigned NOT NULL DEFAULT 0,
  contact_notified_id bigint(20) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY uuid (uuid),
  KEY status_last (status,last_message_id),
  KEY assignee_status (assignee_id,status),
  KEY contact_id (contact_id),
  KEY updated_at (updated_at)
) {$collate};",
            "CREATE TABLE {$messages} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  conversation_id bigint(20) unsigned NOT NULL,
  sender_type varchar(10) NOT NULL,
  sender_id bigint(20) unsigned DEFAULT NULL,
  body longtext NOT NULL,
  attachments longtext NULL,
  is_internal tinyint(1) NOT NULL DEFAULT 0,
  external_id varchar(190) DEFAULT NULL,
  created_at datetime NOT NULL,
  read_at datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  KEY conversation_id (conversation_id,id),
  KEY external_id (external_id)
) {$collate};",
        ];
    }

    /** Remove tables and the version option. Used by uninstall when data cleanup is on. */
    public static function drop(): void
    {
        global $wpdb;
        foreach (self::tables() as $table) {
            $wpdb->query($wpdb->prepare('DROP TABLE IF EXISTS %i', $table));
        }
        delete_option(self::OPTION_VERSION);
        delete_option(Store::OPTION_TAGS);
        delete_option(Blocklist::OPTION);
    }
}
