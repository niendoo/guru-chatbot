<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
class Guru_CB_Frontend {
	public static function register(): void {
		add_action('wp_enqueue_scripts', array(__CLASS__, 'assets'));
		add_action('wp_footer', array(__CLASS__, 'render'));
	}

	public static function assets(): void {
		$settings = Guru_CB_Settings::get_all();
		if (empty($settings['widget_enabled'])) {
			return;
		}

		wp_enqueue_style('guru-cb-widget', GURU_CB_PLUGIN_URL . 'assets/frontend/widget.css', array(), GURU_CB_VERSION);
		wp_enqueue_script('guru-cb-widget', GURU_CB_PLUGIN_URL . 'assets/frontend/widget.js', array(), GURU_CB_VERSION, true);

		wp_localize_script('guru-cb-widget', 'GuruChatBotConfig', array(
			'endpoint'       => rest_url('guru-chatbot/v1/chat'),
			'endpointStream' => admin_url('admin-ajax.php') . '?action=guru_cb_stream',
			'welcome'        => (string) ($settings['widget_welcome_message'] ?? ''),
			'citationsLabel' => (string) ($settings['widget_citations_label'] ?? 'Learn more:'),
			'botName'        => (string) ($settings['widget_bot_name']        ?? 'Guru'),
			'iconUrl'        => esc_url( (string) ($settings['widget_icon_url']  ?? '') ),
			'primary'        => (string) ($settings['widget_primary_color']   ?? '#111827'),
			'position'       => (string) ($settings['widget_position']        ?? 'right'),
			'nonce'          => wp_create_nonce('guru_cb_chat'),
			'turnstile'      => array(
				'enabled' => !empty($settings['turnstile_enabled']),
				'siteKey' => (string) ($settings['turnstile_site_key'] ?? ''),
			),
		));
	}

	public static function render(): void {
		$settings = Guru_CB_Settings::get_all();
		if (empty($settings['widget_enabled'])) {
			return;
		}
		include GURU_CB_PLUGIN_DIR . 'templates/widget.php';
	}
}

