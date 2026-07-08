<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
class Guru_CB_Settings {
	private const OPTION = 'guru_cb_settings';

	public static function defaults(): array {
		return array(
			'provider' => 'openai',
			'openai_api_key' => '',
			'gemini_api_key' => '',
			'chat_model_openai' => 'gpt-4o-mini',
			'chat_model_gemini' => 'gemini-2.5-flash',
			'embedding_provider' => 'openai',
			'embedding_model_openai'  => 'text-embedding-3-large',
			'embedding_model_gemini'  => 'embedding-001',
			'temperature'             => 0.2,
			'max_tokens'              => 400,
			'context_top_k'           => 4,
			'candidate_pool'          => 40,
			'confidence_threshold'    => 0.25,
			'chunk_target_tokens' => 550,
			'chunk_overlap_tokens' => 90,
			'index_include_post_types' => array('page', 'post'),
			'index_include_taxonomies' => array('category', 'post_tag'),
			'index_include_menus' => true,
			'index_include_products' => true,
			'index_include_acf' => true,
			'index_include_seo_meta' => false,
			'index_include_pdfs' => false,
			'widget_enabled' => true,
			'widget_position' => 'right',
			'widget_theme' => 'auto',
			'widget_primary_color' => '#111827',
			'widget_welcome_message' => 'Hi! How can I help?',
			'widget_citations_label' => 'Learn more:',
			'widget_suggested_questions' => array(),
			'widget_bot_name'             => 'Guru',
			'widget_icon_url'             => '',
			'widget_contact_url'          => '',
			'widget_contact_phone'        => '',
			'widget_fallback_links'       => '',
			'rate_limit_per_minute'       => 20,
			'retention_days' => 30,
			'anonymous_mode' => true,
			'turnstile_enabled' => false,
			'turnstile_site_key' => '',
			'turnstile_secret' => '',
			'preserve_data_on_uninstall' => false,
		);
	}

	public static function get_all(): array {
		$stored = get_option(self::OPTION, array());
		$stored = is_array($stored) ? $stored : array();
		return array_merge(self::defaults(), $stored);
	}

	public static function update(array $settings): void {
		update_option(self::OPTION, $settings, false);
	}
}

