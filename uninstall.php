<?php
/**
 * Guru ChatBot Uninstall
 *
 * This file handles the cleanup when the plugin is deleted.
 */

if (!defined('WP_UNINSTALL_PLUGIN')) {
	exit;
}

global $wpdb;

// Check if user wants to keep data
$guru_cb_settings = get_option('guru_cb_settings', array());
if (!empty($guru_cb_settings['preserve_data_on_uninstall'])) {
	return;
}

// Drop all custom tables
$guru_cb_tables = array('chunks', 'embeddings', 'conversations', 'messages', 'events');
foreach ($guru_cb_tables as $guru_cb_t) {
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
	$wpdb->query("DROP TABLE IF EXISTS `{$wpdb->prefix}guru_cb_{$guru_cb_t}`");
	// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
}

// Delete options
delete_option('guru_cb_settings');
delete_option('guru_cb_db_version');

// Clear cron
wp_clear_scheduled_hook('guru_cb_cleanup_daily');
