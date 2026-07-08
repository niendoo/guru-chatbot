<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
class Guru_CB_MySQL_Vector_Store {
	public function delete_source(string $source_type, int $source_id): void {
		global $wpdb;

		$chunks = Guru_CB_DB::table('chunks');
		$emb = Guru_CB_DB::table('embeddings');

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$ids = $wpdb->get_col($wpdb->prepare("
			SELECT id FROM {$chunks} WHERE source_type = %s AND source_id = %d
		", $source_type, $source_id));

		if (is_array($ids) && !empty($ids)) {
			$placeholders = implode(',', array_fill(0, count($ids), '%d'));
			// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
			$wpdb->query($wpdb->prepare("DELETE FROM {$emb} WHERE chunk_id IN ({$placeholders})", $ids));
		}
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->delete($chunks, array('source_type' => $source_type, 'source_id' => $source_id));
	}

	public function insert_chunk(array $chunk_row): int {
		global $wpdb;
		$table = Guru_CB_DB::table('chunks');
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$ok = $wpdb->insert($table, $chunk_row);
		if (false === $ok) {
			Guru_CB_Analytics_Service::event('error', array(
				'where' => 'db_insert_chunk',
				'error' => (string) $wpdb->last_error,
			));
			return 0;
		}
		return (int) $wpdb->insert_id;
	}

	public function upsert_embedding(int $chunk_id, string $provider, string $model, array $vec): void {
		global $wpdb;
		$table = Guru_CB_DB::table('embeddings');

		$normed = Guru_CB_Vector_Math::normalize($vec);
		$blob   = Guru_CB_Vector_Math::pack_f32($normed);
		$now    = gmdate('Y-m-d H:i:s');
		$dims   = count($normed);

		// Use a raw query so we can leverage ON DUPLICATE KEY UPDATE against
		// the UNIQUE KEY (chunk_id, provider, model) added in DB 0.1.0.
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$sql = $wpdb->prepare(
			"INSERT INTO {$table}
				(chunk_id, provider, model, dims, norm, embedding, updated_at)
			VALUES (%d, %s, %s, %d, %f, %s, %s)
			ON DUPLICATE KEY UPDATE
				dims       = VALUES(dims),
				norm       = VALUES(norm),
				embedding  = VALUES(embedding),
				updated_at = VALUES(updated_at)",
			$chunk_id,
			$provider,
			$model,
			$dims,
			1.0,
			$blob,
			$now
		);

		$ok = $wpdb->query($sql);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if (false === $ok) {
			Guru_CB_Analytics_Service::event('error', array(
				'where' => 'db_upsert_embedding',
				'error' => (string) $wpdb->last_error,
			));
		}
	}

	public function keyword_candidates(string $query, ?string $lang, int $limit, ?string $source_type = null): array {
		global $wpdb;
		$table = Guru_CB_DB::table('chunks');

		$where = '1=1';
		if (is_string($lang) && '' !== $lang) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$where = $wpdb->prepare("lang = %s", $lang);
		}
		if (null !== $source_type) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$where .= $wpdb->prepare(" AND source_type = %s", $source_type);
		}

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$has_fulltext = (int) $wpdb->get_var($wpdb->prepare("
			SELECT COUNT(1)
			FROM INFORMATION_SCHEMA.STATISTICS
			WHERE TABLE_SCHEMA = DATABASE()
				AND TABLE_NAME = %s
				AND INDEX_TYPE = 'FULLTEXT'
				AND INDEX_NAME = 'chunk_text_ft'
		", $table));

		$sql = $wpdb->prepare("
			SELECT id, title, url, chunk_text, source_type, source_id, lang, updated_at
			FROM {$table}
			WHERE {$where}
			ORDER BY updated_at DESC
			LIMIT %d
		", $limit);

		if ($has_fulltext > 0) {
			$sql = $wpdb->prepare("
				SELECT id, title, url, chunk_text, source_type, source_id, lang, updated_at,
					MATCH(chunk_text) AGAINST (%s IN NATURAL LANGUAGE MODE) AS score
				FROM {$table}
				WHERE {$where}
					AND MATCH(chunk_text) AGAINST (%s IN NATURAL LANGUAGE MODE)
				ORDER BY score DESC
				LIMIT %d
			", $query, $query, $limit);
		}

		$rows = $wpdb->get_results($sql, ARRAY_A);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
		return is_array($rows) ? $rows : array();
	}

	public function embeddings_for_chunk_ids(array $chunk_ids, string $provider, string $model): array {
		global $wpdb;
		if (empty($chunk_ids)) {
			return array();
		}

		$placeholders = implode(',', array_fill(0, count($chunk_ids), '%d'));
		$table = Guru_CB_DB::table('embeddings');

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
		$sql = $wpdb->prepare(
			"SELECT chunk_id, dims, embedding
			FROM {$table}
			WHERE provider = %s AND model = %s AND chunk_id IN ({$placeholders})",
			array_merge(array($provider, $model), $chunk_ids)
		);

		$rows = $wpdb->get_results($sql, ARRAY_A);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = is_array($rows) ? $rows : array();
		$found = array();
		foreach ($rows as $r) {
			$found[(int) $r['chunk_id']] = true;
		}

		$missing = array();
		foreach ($chunk_ids as $cid) {
			$cid = (int) $cid;
			if (!isset($found[$cid])) {
				$missing[] = $cid;
			}
		}

		if (empty($missing)) {
			return $rows;
		}

		$placeholders2 = implode(',', array_fill(0, count($missing), '%d'));
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
		$sql2 = $wpdb->prepare(
			"SELECT e.chunk_id, e.dims, e.embedding
			FROM {$table} e
			INNER JOIN (
				SELECT chunk_id, MAX(updated_at) AS mu
				FROM {$table}
				WHERE provider = %s AND chunk_id IN ({$placeholders2})
				GROUP BY chunk_id
			) x
				ON e.chunk_id = x.chunk_id AND e.updated_at = x.mu
			WHERE e.provider = %s",
			array_merge(array($provider), $missing, array($provider))
		);

		$rows2 = $wpdb->get_results($sql2, ARRAY_A);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if (is_array($rows2) && !empty($rows2)) {
			$rows = array_merge($rows, $rows2);
		}

		return $rows;
	}
	public function truncate_all(): void {
		global $wpdb;
		$guru_cb_chunks = Guru_CB_DB::table('chunks');
		$guru_cb_embeddings = Guru_CB_DB::table('embeddings');
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query("TRUNCATE TABLE {$guru_cb_chunks}");
		$wpdb->query("TRUNCATE TABLE {$guru_cb_embeddings}");
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.NoCaching
	}
}
