<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
class Guru_CB_Sync_Service {
	public static function register(): void {
		Guru_CB_Job_Runner::register();
		add_action('save_post', array(__CLASS__, 'on_save_post'), 10, 3);
		add_action('edited_term', array(__CLASS__, 'on_edited_term'), 10, 3);
		add_action('wp_update_nav_menu', array(__CLASS__, 'on_update_menu'), 10, 1);
		add_action('add_attachment', array(__CLASS__, 'on_attachment'), 10, 1);
		add_action('edit_attachment', array(__CLASS__, 'on_attachment'), 10, 1);
		add_action('guru_cb_cleanup_daily', array(__CLASS__, 'cleanup_daily'), 10, 0);
	}

	public static function on_save_post(int $post_id, WP_Post $post, bool $update): void {
		if (wp_is_post_revision($post_id) || wp_is_post_autosave($post_id)) {
			return;
		}

		if ('publish' !== $post->post_status) {
			return;
		}

		if ('product' === $post->post_type) {
			Guru_CB_Job_Runner::enqueue_index_product($post_id);
			return;
		}

		Guru_CB_Job_Runner::enqueue_index_post($post_id);
	}

	public static function on_edited_term(int $term_id, int $tt_id, string $taxonomy): void {
		Guru_CB_Job_Runner::enqueue_index_term($term_id, $taxonomy);
	}

	public static function on_update_menu(int $menu_id): void {
		Guru_CB_Job_Runner::enqueue_index_menu($menu_id);
	}

	public static function on_attachment(int $attachment_id): void {
		$settings = Guru_CB_Settings::get_all();
		if (empty($settings['index_include_pdfs'])) {
			return;
		}
		$mime = (string) get_post_mime_type($attachment_id);
		if ('application/pdf' !== $mime) {
			return;
		}
		Guru_CB_Job_Runner::enqueue_index_pdf($attachment_id);
	}

	public static function cleanup_daily(): void {
		global $wpdb;
		$settings = Guru_CB_Settings::get_all();
		$days = max(1, (int) ($settings['retention_days'] ?? 30));
		$cutoff = gmdate('Y-m-d H:i:s', time() - ($days * DAY_IN_SECONDS));

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$conversations = Guru_CB_DB::table('conversations');
		$messages = Guru_CB_DB::table('messages');
		$events = Guru_CB_DB::table('events');

		$ids = $wpdb->get_col($wpdb->prepare("SELECT id FROM {$conversations} WHERE updated_at < %s", $cutoff));
		if (is_array($ids) && !empty($ids)) {
			$placeholders = implode(',', array_fill(0, count($ids), '%d'));
			// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
			$wpdb->query($wpdb->prepare("DELETE FROM {$messages} WHERE conversation_id IN ({$placeholders})", $ids));
			// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
			$wpdb->query($wpdb->prepare("DELETE FROM {$conversations} WHERE id IN ({$placeholders})", $ids));
		}

		$wpdb->query($wpdb->prepare("DELETE FROM {$events} WHERE created_at < %s", $cutoff));
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
	}
}
