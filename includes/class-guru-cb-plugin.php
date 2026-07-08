<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
class Guru_CB_Plugin {
	private static ?Guru_CB_Plugin $instance = null;

	public static function instance(): Guru_CB_Plugin {
		if (null === self::$instance) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	public function init(): void {
		require_once GURU_CB_PLUGIN_DIR . 'includes/class-guru-cb-db.php';
		require_once GURU_CB_PLUGIN_DIR . 'includes/class-guru-cb-settings.php';

		// Run any pending schema migrations (fast no-op when already current).
		Guru_CB_DB::maybe_migrate();

		require_once GURU_CB_PLUGIN_DIR . 'includes/class-guru-cb-crypto.php';
		require_once GURU_CB_PLUGIN_DIR . 'includes/class-guru-cb-http.php';
		require_once GURU_CB_PLUGIN_DIR . 'includes/class-guru-cb-rate-limit.php';
		require_once GURU_CB_PLUGIN_DIR . 'includes/class-guru-cb-lang.php';
		require_once GURU_CB_PLUGIN_DIR . 'providers/interface-guru-cb-provider.php';
		require_once GURU_CB_PLUGIN_DIR . 'providers/class-guru-cb-openai-provider.php';
		require_once GURU_CB_PLUGIN_DIR . 'providers/class-guru-cb-gemini-provider.php';
		require_once GURU_CB_PLUGIN_DIR . 'vector-db/class-guru-cb-vector-math.php';
		require_once GURU_CB_PLUGIN_DIR . 'vector-db/class-guru-cb-mysql-vector-store.php';
		require_once GURU_CB_PLUGIN_DIR . 'services/class-guru-cb-extractor-service.php';
		require_once GURU_CB_PLUGIN_DIR . 'services/class-guru-cb-chunking-service.php';
		require_once GURU_CB_PLUGIN_DIR . 'services/class-guru-cb-embedding-service.php';
		require_once GURU_CB_PLUGIN_DIR . 'services/class-guru-cb-retrieval-service.php';
		require_once GURU_CB_PLUGIN_DIR . 'services/class-guru-cb-prompt-service.php';
		require_once GURU_CB_PLUGIN_DIR . 'services/class-guru-cb-chat-service.php';
		require_once GURU_CB_PLUGIN_DIR . 'services/class-guru-cb-analytics-service.php';
		require_once GURU_CB_PLUGIN_DIR . 'services/class-guru-cb-crawler-service.php';
		require_once GURU_CB_PLUGIN_DIR . 'services/class-guru-cb-pdf-service.php';
		require_once GURU_CB_PLUGIN_DIR . 'services/class-guru-cb-index-service.php';
		require_once GURU_CB_PLUGIN_DIR . 'services/class-guru-cb-job-runner.php';
		require_once GURU_CB_PLUGIN_DIR . 'services/class-guru-cb-sync-service.php';
		require_once GURU_CB_PLUGIN_DIR . 'api/class-guru-cb-rest.php';
		require_once GURU_CB_PLUGIN_DIR . 'admin/class-guru-cb-admin.php';
		require_once GURU_CB_PLUGIN_DIR . 'frontend/class-guru-cb-frontend.php';

		Guru_CB_REST::register();
		Guru_CB_Admin::register();
		Guru_CB_Frontend::register();
		Guru_CB_Sync_Service::register();
	}
}
