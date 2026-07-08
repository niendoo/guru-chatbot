<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
class Guru_CB_Admin {
	public static function register(): void {
		add_action('admin_menu', array(__CLASS__, 'menu'));
		add_action('admin_enqueue_scripts', array(__CLASS__, 'assets'));
		add_action('admin_post_guru_cb_save_settings', array(__CLASS__, 'save_settings'));
		add_action('admin_post_guru_cb_clear_analytics', array(__CLASS__, 'clear_analytics'));
	}

	public static function menu(): void {
		add_menu_page('Guru ChatBot', 'Guru ChatBot', 'manage_options', 'guru-chatbot', array(__CLASS__, 'page_dashboard'), 'dashicons-format-chat', 59);
		add_submenu_page('guru-chatbot', 'Dashboard', 'Dashboard', 'manage_options', 'guru-chatbot', array(__CLASS__, 'page_dashboard'));
		add_submenu_page('guru-chatbot', 'Content Indexing', 'Content Indexing', 'manage_options', 'guru-chatbot-indexing', array(__CLASS__, 'page_indexing'));
		add_submenu_page('guru-chatbot', 'AI Settings', 'AI Settings', 'manage_options', 'guru-chatbot-ai', array(__CLASS__, 'page_ai'));
		add_submenu_page('guru-chatbot', 'Chat Widget', 'Chat Widget', 'manage_options', 'guru-chatbot-widget', array(__CLASS__, 'page_widget'));
		add_submenu_page('guru-chatbot', 'Analytics', 'Analytics', 'manage_options', 'guru-chatbot-analytics', array(__CLASS__, 'page_analytics'));
		add_submenu_page('guru-chatbot', 'Security & Privacy', 'Security & Privacy', 'manage_options', 'guru-chatbot-security', array(__CLASS__, 'page_security'));
	}

	public static function assets(string $hook): void {
		if (strpos($hook, 'guru-chatbot') === false) {
			return;
		}

		wp_enqueue_style('wp-color-picker');
		wp_enqueue_style('guru-cb-admin', GURU_CB_PLUGIN_URL . 'assets/admin/admin.css', array(), GURU_CB_VERSION);
		wp_enqueue_script('guru-cb-admin', GURU_CB_PLUGIN_URL . 'assets/admin/admin.js', array('jquery', 'wp-color-picker'), GURU_CB_VERSION, true);
		wp_localize_script('guru-cb-admin', 'GuruChatBotAdmin', array(
			'restBase' => esc_url_raw(rest_url('guru-chatbot/v1/')),
			'nonce'    => wp_create_nonce('wp_rest'),
		));

		// Load WP media library on the widget settings page so the icon picker works.
		if ( false !== strpos($hook, 'guru-chatbot-widget') ) {
			wp_enqueue_media();
		}
	}

	public static function save_settings(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Forbidden' );
		}

		check_admin_referer( 'guru_cb_save_settings' );

		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$settings = Guru_CB_Settings::get_all();

		if ( array_key_exists( 'provider', $_POST ) ) {
			$settings['provider'] = sanitize_text_field( (string) wp_unslash( $_POST['provider'] ) );
			// Only sync embedding_provider to provider when no explicit embedding_provider was submitted.
			if ( ! array_key_exists( 'embedding_provider', $_POST ) ) {
				$settings['embedding_provider'] = $settings['provider'];
			}
		}
		if ( array_key_exists( 'embedding_provider', $_POST ) ) {
			$settings['embedding_provider'] = sanitize_text_field( (string) wp_unslash( $_POST['embedding_provider'] ) );
		}
		if ( array_key_exists( 'temperature', $_POST ) ) {
			$settings['temperature'] = (float) wp_unslash( $_POST['temperature'] );
		}
		if ( array_key_exists( 'max_tokens', $_POST ) ) {
			$settings['max_tokens'] = max( 1, (int) wp_unslash( $_POST['max_tokens'] ) );
		}

		if ( array_key_exists( 'chat_model_openai', $_POST ) ) {
			$settings['chat_model_openai'] = sanitize_text_field( (string) wp_unslash( $_POST['chat_model_openai'] ) );
		}
		if ( array_key_exists( 'chat_model_gemini', $_POST ) ) {
			$settings['chat_model_gemini'] = sanitize_text_field( (string) wp_unslash( $_POST['chat_model_gemini'] ) );
		}

		if ( array_key_exists( 'embedding_model_openai', $_POST ) ) {
			$settings['embedding_model_openai'] = sanitize_text_field( (string) wp_unslash( $_POST['embedding_model_openai'] ) );
		}
		if ( array_key_exists( 'embedding_model_gemini', $_POST ) ) {
			$settings['embedding_model_gemini'] = sanitize_text_field( (string) wp_unslash( $_POST['embedding_model_gemini'] ) );
		}

		$openai_key = trim( (string) wp_unslash( $_POST['openai_api_key'] ?? '' ) );
		if ( '' !== $openai_key ) {
			$settings['openai_api_key'] = Guru_CB_Crypto::encrypt( $openai_key );
		}
		if ( ! empty( $_POST['clear_openai_api_key'] ) && '1' === (string) wp_unslash( $_POST['clear_openai_api_key'] ) ) {
			$settings['openai_api_key'] = '';
		}
		$gemini_key = trim( (string) wp_unslash( $_POST['gemini_api_key'] ?? '' ) );
		if ( '' !== $gemini_key ) {
			$settings['gemini_api_key'] = Guru_CB_Crypto::encrypt( $gemini_key );
		}
		if ( ! empty( $_POST['clear_gemini_api_key'] ) && '1' === (string) wp_unslash( $_POST['clear_gemini_api_key'] ) ) {
			$settings['gemini_api_key'] = '';
		}

		if ( array_key_exists( 'confidence_threshold', $_POST ) ) {
			$settings['confidence_threshold'] = max( 0.0, min( 1.0, (float) wp_unslash( $_POST['confidence_threshold'] ) ) );
		}
		if ( array_key_exists( 'context_top_k', $_POST ) ) {
			$settings['context_top_k'] = max( 1, (int) wp_unslash( $_POST['context_top_k'] ) );
		}
		if ( array_key_exists( 'candidate_pool', $_POST ) ) {
			$settings['candidate_pool'] = max( 10, (int) wp_unslash( $_POST['candidate_pool'] ) );
		}

		if ( array_key_exists( 'chunk_target_tokens', $_POST ) ) {
			$settings['chunk_target_tokens'] = max( 120, (int) wp_unslash( $_POST['chunk_target_tokens'] ) );
		}
		if ( array_key_exists( 'chunk_overlap_tokens', $_POST ) ) {
			$settings['chunk_overlap_tokens'] = max( 0, (int) wp_unslash( $_POST['chunk_overlap_tokens'] ) );
		}

		if ( array_key_exists( 'widget_enabled', $_POST ) ) {
			$settings['widget_enabled'] = ! empty( $_POST['widget_enabled'] ) && '0' !== (string) wp_unslash( $_POST['widget_enabled'] );
		}
		if ( array_key_exists( 'widget_position', $_POST ) ) {
			$settings['widget_position'] = in_array( (string) wp_unslash( $_POST['widget_position'] ), array( 'left', 'right' ), true ) ? (string) wp_unslash( $_POST['widget_position'] ) : $settings['widget_position'];
		}
		if ( array_key_exists( 'widget_primary_color', $_POST ) ) {
			$settings['widget_primary_color'] = sanitize_hex_color( (string) wp_unslash( $_POST['widget_primary_color'] ) ) ?: $settings['widget_primary_color'];
		}
		if ( array_key_exists( 'widget_welcome_message', $_POST ) ) {
			$settings['widget_welcome_message'] = sanitize_text_field( (string) wp_unslash( $_POST['widget_welcome_message'] ) );
		}
		if ( array_key_exists( 'widget_citations_label', $_POST ) ) {
			$settings['widget_citations_label'] = sanitize_text_field( (string) wp_unslash( $_POST['widget_citations_label'] ) );
		}
		if ( array_key_exists( 'widget_bot_name', $_POST ) ) {
			$settings['widget_bot_name'] = sanitize_text_field( (string) wp_unslash( $_POST['widget_bot_name'] ) );
		}
		if ( array_key_exists( 'widget_icon_url', $_POST ) ) {
			$icon_url = esc_url_raw( trim( (string) wp_unslash( $_POST['widget_icon_url'] ) ) );
			if ( '' === $icon_url || str_starts_with( $icon_url, home_url() ) ) {
				$settings['widget_icon_url'] = $icon_url;
			}
		}
		if ( array_key_exists( 'widget_contact_url', $_POST ) ) {
			$settings['widget_contact_url'] = esc_url_raw( trim( (string) wp_unslash( $_POST['widget_contact_url'] ) ) );
		}
		if ( array_key_exists( 'widget_contact_phone', $_POST ) ) {
			$settings['widget_contact_phone'] = sanitize_text_field( trim( (string) wp_unslash( $_POST['widget_contact_phone'] ) ) );
		}
		if ( array_key_exists( 'widget_fallback_links', $_POST ) ) {
			$settings['widget_fallback_links'] = sanitize_textarea_field( (string) wp_unslash( $_POST['widget_fallback_links'] ) );
		}

		if ( array_key_exists( 'index_include_menus', $_POST ) ) {
			$settings['index_include_menus'] = ! empty( $_POST['index_include_menus'] ) && '0' !== (string) wp_unslash( $_POST['index_include_menus'] );
		}
		if ( array_key_exists( 'index_include_products', $_POST ) ) {
			$settings['index_include_products'] = ! empty( $_POST['index_include_products'] ) && '0' !== (string) wp_unslash( $_POST['index_include_products'] );
		}
		if ( array_key_exists( 'index_include_acf', $_POST ) ) {
			$settings['index_include_acf'] = ! empty( $_POST['index_include_acf'] ) && '0' !== (string) wp_unslash( $_POST['index_include_acf'] );
		}
		if ( array_key_exists( 'index_include_seo_meta', $_POST ) ) {
			$settings['index_include_seo_meta'] = ! empty( $_POST['index_include_seo_meta'] ) && '0' !== (string) wp_unslash( $_POST['index_include_seo_meta'] );
		}
		if ( array_key_exists( 'index_include_pdfs', $_POST ) ) {
			$settings['index_include_pdfs'] = ! empty( $_POST['index_include_pdfs'] ) && '0' !== (string) wp_unslash( $_POST['index_include_pdfs'] );
		}

		if ( array_key_exists( 'index_include_post_types_present', $_POST ) ) {
			$pts = isset( $_POST['index_include_post_types'] ) ? (array) wp_unslash( $_POST['index_include_post_types'] ) : array();
			$pts = array_values( array_unique( array_filter( array_map( 'sanitize_key', $pts ) ) ) );
			if ( empty( $pts ) ) {
				$pts = array( 'page', 'post' );
			}
			$settings['index_include_post_types'] = $pts;
		}

		if ( array_key_exists( 'rate_limit_per_minute', $_POST ) ) {
			$settings['rate_limit_per_minute'] = max( 1, (int) wp_unslash( $_POST['rate_limit_per_minute'] ) );
		}
		if ( array_key_exists( 'retention_days', $_POST ) ) {
			$settings['retention_days'] = max( 1, (int) wp_unslash( $_POST['retention_days'] ) );
		}
		if ( array_key_exists( 'anonymous_mode', $_POST ) ) {
			$settings['anonymous_mode'] = ! empty( $_POST['anonymous_mode'] ) && '0' !== (string) wp_unslash( $_POST['anonymous_mode'] );
		}
		if ( array_key_exists( 'turnstile_enabled', $_POST ) ) {
			$settings['turnstile_enabled'] = ! empty( $_POST['turnstile_enabled'] ) && '0' !== (string) wp_unslash( $_POST['turnstile_enabled'] );
		}
		if ( array_key_exists( 'preserve_data_on_uninstall', $_POST ) ) {
			$settings['preserve_data_on_uninstall'] = ! empty( $_POST['preserve_data_on_uninstall'] ) && '0' !== (string) wp_unslash( $_POST['preserve_data_on_uninstall'] );
		}

		if ( array_key_exists( 'turnstile_site_key', $_POST ) ) {
			$turnstile_site_key = trim( (string) wp_unslash( $_POST['turnstile_site_key'] ) );
			$settings['turnstile_site_key'] = $turnstile_site_key;
		}
		$turnstile_secret = trim( (string) wp_unslash( $_POST['turnstile_secret'] ?? '' ) );
		if ( '' !== $turnstile_secret ) {
			$settings['turnstile_secret'] = Guru_CB_Crypto::encrypt( $turnstile_secret );
		}
		if ( ! empty( $_POST['clear_turnstile_secret'] ) && '1' === (string) wp_unslash( $_POST['clear_turnstile_secret'] ) ) {
			$settings['turnstile_secret'] = '';
		}

		Guru_CB_Settings::update( $settings );

		$return_page = sanitize_text_field( (string) wp_unslash( $_POST['return_page'] ?? 'guru-chatbot' ) );
		// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		wp_safe_redirect( add_query_arg( array( 'page' => $return_page, 'updated' => '1' ), admin_url( 'admin.php' ) ) );
		exit;
	}

	public static function clear_analytics(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Forbidden' );
		}

		check_admin_referer( 'guru_cb_clear_analytics' );

		global $wpdb;
		$guru_cb_events = Guru_CB_DB::table( 'events' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$wpdb->query( "TRUNCATE TABLE {$guru_cb_events}" );

		wp_safe_redirect( add_query_arg( array( 'page' => 'guru-chatbot-analytics', 'cleared' => '1' ), admin_url( 'admin.php' ) ) );
		exit;
	}

	public static function page_dashboard(): void {
		include __DIR__ . '/views/page-dashboard.php';
	}

	public static function page_indexing(): void {
		include __DIR__ . '/views/page-indexing.php';
	}

	public static function page_ai(): void {
		include __DIR__ . '/views/page-ai.php';
	}

	public static function page_widget(): void {
		include __DIR__ . '/views/page-widget.php';
	}

	public static function page_analytics(): void {
		include __DIR__ . '/views/page-analytics.php';
	}

	public static function page_security(): void {
		include __DIR__ . '/views/page-security.php';
	}
}
