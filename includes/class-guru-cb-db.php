<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
class Guru_CB_DB {
	public const DB_VERSION = '0.3.1';

	public static function table(string $suffix): string {
		global $wpdb;
		return $wpdb->prefix . 'guru_cb_' . $suffix;
	}

	public static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();

		$chunks = self::table('chunks');
		$embeddings = self::table('embeddings');
		$conversations = self::table('conversations');
		$messages = self::table('messages');
		$events = self::table('events');
		$skips = self::table('skips');

		dbDelta("
			CREATE TABLE {$chunks} (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				content_hash CHAR(64) NOT NULL,
				source_type VARCHAR(32) NOT NULL,
				source_id BIGINT UNSIGNED NOT NULL,
				lang VARCHAR(20) NOT NULL,
				title TEXT NULL,
				url TEXT NULL,
				chunk_index INT NOT NULL,
				heading_path TEXT NULL,
				chunk_text LONGTEXT NOT NULL,
				token_count INT NOT NULL DEFAULT 0,
				updated_at DATETIME NOT NULL,
				PRIMARY KEY (id),
				KEY source (source_type, source_id),
				KEY lang_updated (lang, updated_at),
				KEY content_hash (content_hash)
			) {$charset};
		");

		dbDelta("
			CREATE TABLE {$embeddings} (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				chunk_id BIGINT UNSIGNED NOT NULL,
				provider VARCHAR(32) NOT NULL,
				model VARCHAR(64) NOT NULL,
				dims INT NOT NULL,
				norm FLOAT NOT NULL DEFAULT 1,
				embedding LONGBLOB NOT NULL,
				updated_at DATETIME NOT NULL,
				PRIMARY KEY (id),
				UNIQUE KEY chunk_provider_model (chunk_id, provider, model),
				KEY provider_model (provider, model)
			) {$charset};
		");

		dbDelta("
			CREATE TABLE {$conversations} (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				session_id CHAR(64) NOT NULL,
				user_ip_hash CHAR(64) NULL,
				user_agent TEXT NULL,
				lang VARCHAR(20) NOT NULL,
				created_at DATETIME NOT NULL,
				updated_at DATETIME NOT NULL,
				PRIMARY KEY (id),
				KEY session_id (session_id),
				KEY user_ip_hash (user_ip_hash),
				KEY lang (lang)
			) {$charset};
		");

		dbDelta("
			CREATE TABLE {$messages} (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				conversation_id BIGINT UNSIGNED NOT NULL,
				role VARCHAR(16) NOT NULL,
				content LONGTEXT NOT NULL,
				citations_json LONGTEXT NULL,
				latency_ms INT NULL,
				provider VARCHAR(32) NULL,
				model VARCHAR(64) NULL,
				created_at DATETIME NOT NULL,
				PRIMARY KEY (id),
				KEY conversation_id (conversation_id),
				KEY created_at (created_at)
			) {$charset};
		");

		dbDelta("
			CREATE TABLE {$events} (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				type VARCHAR(32) NOT NULL,
				meta_json LONGTEXT NOT NULL,
				created_at DATETIME NOT NULL,
				PRIMARY KEY (id),
				KEY type (type),
				KEY created_at (created_at)
			) {$charset};
		");

		dbDelta("
			CREATE TABLE {$skips} (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				source_type VARCHAR(32) NOT NULL,
				source_id BIGINT UNSIGNED NOT NULL,
				taxonomy VARCHAR(32) NULL,
				title TEXT NULL,
				reason TEXT NULL,
				created_at DATETIME NOT NULL,
				PRIMARY KEY (id),
				UNIQUE KEY source (source_type, source_id, taxonomy),
				KEY created_at (created_at)
			) {$charset};
		");

		self::maybe_add_fulltext($chunks);

		update_option('guru_cb_db_version', self::DB_VERSION, false);
	}

	/**
	 * Run any pending schema migrations. Called on every plugins_loaded; fast
	 * no-op when the stored version already matches DB_VERSION.
	 */
	public static function maybe_migrate(): void {
		$stored = (string) get_option('guru_cb_db_version', '0.0.0');
		if (version_compare($stored, self::DB_VERSION, '>=')) {
			return;
		}

		global $wpdb;
		$embeddings = self::table('embeddings');

		// v0.2.0 — Add UNIQUE KEY (chunk_id, provider, model) and deduplicate.
		if (version_compare($stored, '0.2.0', '<')) {
			// First remove duplicates, keeping only the most recent row per group.
			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$wpdb->query("
				DELETE e1
				FROM {$embeddings} e1
				INNER JOIN {$embeddings} e2
					ON  e1.chunk_id  = e2.chunk_id
					AND e1.provider  = e2.provider
					AND e1.model     = e2.model
					AND e1.id < e2.id
			");
			// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter

			// Drop the old non-unique chunk key if present, then add the unique one.
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$has_old_key = (int) $wpdb->get_var($wpdb->prepare("
				SELECT COUNT(1)
				FROM INFORMATION_SCHEMA.STATISTICS
				WHERE TABLE_SCHEMA = DATABASE()
					AND TABLE_NAME  = %s
					AND INDEX_NAME  = 'chunk'
			", $embeddings));
			if ($has_old_key > 0) {
				// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
				$wpdb->query("ALTER TABLE {$embeddings} DROP KEY chunk");
				// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
			}

			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$has_unique = (int) $wpdb->get_var($wpdb->prepare("
				SELECT COUNT(1)
				FROM INFORMATION_SCHEMA.STATISTICS
				WHERE TABLE_SCHEMA = DATABASE()
					AND TABLE_NAME  = %s
					AND INDEX_NAME  = 'chunk_provider_model'
			", $embeddings));
			if ($has_unique === 0) {
				// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
				$result = $wpdb->query("ALTER TABLE {$embeddings} ADD UNIQUE KEY chunk_provider_model (chunk_id, provider, model)");
				// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
				if (false === $result) {
					// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
					error_log('Guru ChatBot: migration 0.2.0 UNIQUE KEY failed — ' . $wpdb->last_error);
				}
			}
		}

		// Ensure all tables from current DB_VERSION are installed.
		self::install();

		// v0.3.1 — Migrate existing skips to the new table if not already done.
		if (version_compare($stored, '0.3.1', '<')) {
			$old_skips = get_option('guru_cb_index_skips', array());
			if (!empty($old_skips) && is_array($old_skips)) {
				$skips_table = self::table('skips');
				foreach ($old_skips as $s) {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
					$wpdb->replace($skips_table, array(
						'source_type' => (string) ($s['type'] ?? 'unknown'),
						'source_id'   => (int) ($s['id'] ?? 0),
						'title'       => (string) ($s['title'] ?? 'ID ' . ($s['id'] ?? '?')),
						'reason'      => (string) ($s['reason'] ?? ''),
						'created_at'  => current_time('mysql'),
					));
				}
			}
		}

		update_option('guru_cb_db_version', self::DB_VERSION, false);
	}

	private static function maybe_add_fulltext(string $chunks_table): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$has_fulltext = $wpdb->get_var($wpdb->prepare("
			SELECT COUNT(1)
			FROM INFORMATION_SCHEMA.STATISTICS
			WHERE TABLE_SCHEMA = DATABASE()
				AND TABLE_NAME = %s
				AND INDEX_TYPE = 'FULLTEXT'
				AND COLUMN_NAME = 'chunk_text'
		", $chunks_table));

		if ((int) $has_fulltext > 0) {
			return;
		}

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
		$result = $wpdb->query("ALTER TABLE {$chunks_table} ADD FULLTEXT KEY chunk_text_ft (chunk_text)");
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
		if (false === $result && '' !== (string) $wpdb->last_error) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			error_log('Guru ChatBot: FULLTEXT index creation failed on ' . $chunks_table . ' — ' . $wpdb->last_error);
		}
	}
}

