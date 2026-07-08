<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
class Guru_CB_Activator {
	public static function activate(): void {
		require_once __DIR__ . '/class-guru-cb-db.php';
		require_once __DIR__ . '/class-guru-cb-settings.php';

		Guru_CB_DB::install();

		if (false === get_option('guru_cb_settings', false)) {
			add_option('guru_cb_settings', Guru_CB_Settings::defaults(), '', false);
		}

		if (!wp_next_scheduled('guru_cb_cleanup_daily')) {
			wp_schedule_event(time() + 300, 'daily', 'guru_cb_cleanup_daily');
		}
	}
}
