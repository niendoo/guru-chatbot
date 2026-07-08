<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
class Guru_CB_Job_Runner {
	public const ACTION_INDEX_POST = 'guru_cb_index_post';
	public const ACTION_INDEX_TERM = 'guru_cb_index_term';
	public const ACTION_INDEX_MENU = 'guru_cb_index_menu';
	public const ACTION_INDEX_PRODUCT = 'guru_cb_index_product';
	public const ACTION_INDEX_PDF = 'guru_cb_index_pdf';
	public const ACTION_INDEX_ALL = 'guru_cb_index_all';

	public static function register(): void {
		add_action(self::ACTION_INDEX_POST, array(__CLASS__, 'handle_index_post'), 10, 1);
		add_action(self::ACTION_INDEX_TERM, array(__CLASS__, 'handle_index_term'), 10, 2);
		add_action(self::ACTION_INDEX_MENU, array(__CLASS__, 'handle_index_menu'), 10, 1);
		add_action(self::ACTION_INDEX_PRODUCT, array(__CLASS__, 'handle_index_product'), 10, 1);
		add_action(self::ACTION_INDEX_PDF, array(__CLASS__, 'handle_index_pdf'), 10, 1);
		add_action(self::ACTION_INDEX_ALL, array(__CLASS__, 'handle_index_all'), 10, 0);
	}

	public static function enqueue_index_all(): void {
		if (function_exists('as_enqueue_async_action')) {
			as_enqueue_async_action(self::ACTION_INDEX_ALL, array(), 'guru-chatbot');
			return;
		}
		wp_schedule_single_event(time() + 5, self::ACTION_INDEX_ALL, array());
	}

	public static function enqueue_index_post(int $post_id): void {
		$args = array($post_id);
		if (function_exists('as_enqueue_async_action')) {
			as_enqueue_async_action(self::ACTION_INDEX_POST, $args, 'guru-chatbot');
			return;
		}
		wp_schedule_single_event(time() + 5, self::ACTION_INDEX_POST, $args);
	}

	public static function enqueue_index_term(int $term_id, string $taxonomy): void {
		$args = array($term_id, $taxonomy);
		if (function_exists('as_enqueue_async_action')) {
			as_enqueue_async_action(self::ACTION_INDEX_TERM, $args, 'guru-chatbot');
			return;
		}
		wp_schedule_single_event(time() + 5, self::ACTION_INDEX_TERM, $args);
	}

	public static function enqueue_index_menu(int $menu_id): void {
		$args = array($menu_id);
		if (function_exists('as_enqueue_async_action')) {
			as_enqueue_async_action(self::ACTION_INDEX_MENU, $args, 'guru-chatbot');
			return;
		}
		wp_schedule_single_event(time() + 5, self::ACTION_INDEX_MENU, $args);
	}

	public static function enqueue_index_product(int $product_id): void {
		$args = array($product_id);
		if (function_exists('as_enqueue_async_action')) {
			as_enqueue_async_action(self::ACTION_INDEX_PRODUCT, $args, 'guru-chatbot');
			return;
		}
		wp_schedule_single_event(time() + 5, self::ACTION_INDEX_PRODUCT, $args);
	}

	public static function enqueue_index_pdf(int $attachment_id): void {
		$args = array($attachment_id);
		if (function_exists('as_enqueue_async_action')) {
			as_enqueue_async_action(self::ACTION_INDEX_PDF, $args, 'guru-chatbot');
			return;
		}
		wp_schedule_single_event(time() + 5, self::ACTION_INDEX_PDF, $args);
	}

	public static function handle_index_all(): void {
		$settings = Guru_CB_Settings::get_all();
		$crawler = new Guru_CB_Crawler_Service();

		foreach ($crawler->list_post_ids($settings) as $post_id) {
			self::enqueue_index_post((int) $post_id);
		}

		foreach ($crawler->list_term_ids($settings) as $t) {
			self::enqueue_index_term((int) $t['term_id'], (string) $t['taxonomy']);
		}

		if (!empty($settings['index_include_menus'])) {
			foreach ($crawler->list_menu_ids() as $menu_id) {
				self::enqueue_index_menu((int) $menu_id);
			}
		}

		if (!empty($settings['index_include_products'])) {
			foreach ($crawler->list_product_ids() as $product_id) {
				self::enqueue_index_product((int) $product_id);
			}
		}

		if (!empty($settings['index_include_pdfs'])) {
			foreach ($crawler->list_pdf_attachment_ids() as $attachment_id) {
				self::enqueue_index_pdf((int) $attachment_id);
			}
		}
	}

	public static function handle_index_post($post_id_or_args): void {
		$post_id = is_array($post_id_or_args) ? (int) ($post_id_or_args[0] ?? 0) : (int) $post_id_or_args;
		if ($post_id <= 0) {
			return;
		}
		$settings = Guru_CB_Settings::get_all();
		$extractor = new Guru_CB_Extractor_Service();
		$doc = $extractor->extract_post($post_id, $settings);
		if ($doc) {
			Guru_CB_Index_Service::index_doc($doc, $settings);
		}
	}

	public static function handle_index_term($term_id_or_args, $taxonomy = ''): void {
		if (is_array($term_id_or_args)) {
			$term_id = (int) ($term_id_or_args[0] ?? 0);
			$taxonomy = (string) ($term_id_or_args[1] ?? '');
		} else {
			$term_id = (int) $term_id_or_args;
			$taxonomy = (string) $taxonomy;
		}
		if ($term_id <= 0 || '' === $taxonomy) { return; }
		$settings = Guru_CB_Settings::get_all();
		$extractor = new Guru_CB_Extractor_Service();
		$doc = $extractor->extract_term($term_id, $taxonomy, $settings);
		if ($doc) {
			Guru_CB_Index_Service::index_doc($doc, $settings);
		}
	}

	public static function handle_index_menu($menu_id_or_args): void {
		$menu_id = is_array($menu_id_or_args) ? (int) ($menu_id_or_args[0] ?? 0) : (int) $menu_id_or_args;
		if ($menu_id <= 0) {
			return;
		}
		$settings = Guru_CB_Settings::get_all();
		$extractor = new Guru_CB_Extractor_Service();
		$doc = $extractor->extract_menu($menu_id, $settings);
		if ($doc) {
			Guru_CB_Index_Service::index_doc($doc, $settings);
		}
	}

	public static function handle_index_product($product_id_or_args): void {
		$product_id = is_array($product_id_or_args) ? (int) ($product_id_or_args[0] ?? 0) : (int) $product_id_or_args;
		if ($product_id <= 0) {
			return;
		}
		$settings = Guru_CB_Settings::get_all();
		$extractor = new Guru_CB_Extractor_Service();
		$doc = $extractor->extract_product($product_id, $settings);
		if ($doc) {
			Guru_CB_Index_Service::index_doc($doc, $settings);
		}
	}

	public static function handle_index_pdf($attachment_id_or_args): void {
		$attachment_id = is_array($attachment_id_or_args) ? (int) ($attachment_id_or_args[0] ?? 0) : (int) $attachment_id_or_args;
		if ($attachment_id <= 0) {
			return;
		}
		$settings = Guru_CB_Settings::get_all();
		$extractor = new Guru_CB_Extractor_Service();
		$doc = $extractor->extract_pdf_attachment($attachment_id, $settings);
		if ($doc) {
			Guru_CB_Index_Service::index_doc($doc, $settings);
		}
	}
}
