<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
class Guru_CB_Crawler_Service {
	public function list_post_ids(array $settings): array {
		$post_types = (array) ($settings['index_include_post_types'] ?? array());
		if (empty($post_types)) {
			$post_types = get_post_types(array('public' => true), 'names');
			$excluded   = array('attachment', 'revision', 'nav_menu_item');
			$post_types = array_values(array_diff($post_types, $excluded));
		} else {
			// Always force-include event-related custom post types if they exist on the site
			$event_cpts = array('event', 'events', 'tribe_events', 'mec-events', 'ajde_events', 'espresso_events', 'activity', 'activities');
			foreach ($event_cpts as $ecpt) {
				if (post_type_exists($ecpt) && !in_array($ecpt, $post_types, true)) {
					$post_types[] = $ecpt;
				}
			}
		}

		$q = new WP_Query(array(
			'post_type' => $post_types,
			'post_status' => 'publish',
			'fields' => 'ids',
			'posts_per_page' => -1,
			'no_found_rows' => true,
		));
		return array_map('intval', (array) $q->posts);
	}

	public function list_term_ids(array $settings): array {
		$taxes = (array) ($settings['index_include_taxonomies'] ?? array('category', 'post_tag'));
		$out = array();
		foreach ($taxes as $tax) {
			$ids = get_terms(array(
				'taxonomy' => $tax,
				'hide_empty' => false,
				'fields' => 'ids',
			));
			if (is_wp_error($ids) || !is_array($ids)) {
				continue;
			}
			foreach ($ids as $id) {
				$out[] = array('taxonomy' => (string) $tax, 'term_id' => (int) $id);
			}
		}
		return $out;
	}

	public function list_menu_ids(): array {
		$menus = wp_get_nav_menus();
		$out = array();
		foreach ((array) $menus as $m) {
			if (!empty($m->term_id)) {
				$out[] = (int) $m->term_id;
			}
		}
		return $out;
	}

	public function list_product_ids(): array {
		if (!class_exists('WooCommerce')) {
			return array();
		}
		$q = new WP_Query(array(
			'post_type' => 'product',
			'post_status' => 'publish',
			'fields' => 'ids',
			'posts_per_page' => -1,
			'no_found_rows' => true,
		));
		return array_map('intval', (array) $q->posts);
	}

	public function list_pdf_attachment_ids(): array {
		$q = new WP_Query(array(
			'post_type' => 'attachment',
			'post_status' => 'inherit',
			'post_mime_type' => 'application/pdf',
			'fields' => 'ids',
			'posts_per_page' => -1,
			'no_found_rows' => true,
		));
		return array_map('intval', (array) $q->posts);
	}
}

