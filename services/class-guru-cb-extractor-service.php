<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
class Guru_CB_Extractor_Service {

	public function extract_term(int $term_id, string $taxonomy, array $settings): ?array {
		$term = get_term($term_id, $taxonomy);
		if (!$term || is_wp_error($term)) {
			return null;
		}

		$parts = array();
		$parts[] = (string) $term->name;
		if (!empty($term->description)) {
			$parts[] = wp_strip_all_tags((string) $term->description, true);
		}

		if (!empty($settings['index_include_acf']) && function_exists('get_field_objects')) {
			$fields = get_field_objects($taxonomy . '_' . $term_id);
			if (is_array($fields)) {
				foreach ($fields as $f) {
					$label = (string) ($f['label'] ?? '');
					$v = $f['value'] ?? null;
					if (is_string($v) && '' !== trim($v)) {
						$parts[] = $label ? ($label . ': ' . $v) : $v;
					}
				}
			}
		}

		$text = trim(preg_replace('/\s+/', ' ', implode("\n", array_filter($parts))));
		if ('' === $text) {
			return null;
		}

		$url = get_term_link($term);
		return array(
			'source_type' => 'term',
			'source_id' => $term_id,
			'lang' => Guru_CB_Lang::normalize(get_locale()),
			'title' => (string) $term->name,
			'url' => is_string($url) ? $url : '',
			'text' => $text,
			'updated_at' => gmdate('Y-m-d H:i:s'),
		);
	}

	public function extract_menu(int $menu_id, array $settings): ?array {
		$menu = wp_get_nav_menu_object($menu_id);
		if (!$menu) {
			return null;
		}

		$items = wp_get_nav_menu_items($menu_id);
		$lines = array();
		$lines[] = 'Menu: ' . (string) $menu->name;

		foreach ((array) $items as $it) {
			$label = isset($it->title) ? (string) $it->title : '';
			$url = isset($it->url) ? (string) $it->url : '';
			if ('' !== $label) {
				$lines[] = $label . ($url ? ' (' . $url . ')' : '');
			}
		}

		$text = trim(preg_replace('/\s+/', ' ', implode("\n", $lines)));
		if ('' === $text) {
			return null;
		}

		return array(
			'source_type' => 'menu',
			'source_id' => $menu_id,
			'lang' => Guru_CB_Lang::normalize(get_locale()),
			'title' => 'Menu: ' . (string) $menu->name,
			'url' => home_url('/'),
			'text' => $text,
			'updated_at' => gmdate('Y-m-d H:i:s'),
		);
	}

	public function extract_product(int $product_id, array $settings): ?array {
		if (!class_exists('WooCommerce')) {
			return null;
		}

		if (!function_exists('wc_get_product')) {
			return null;
		}

		$p = wc_get_product($product_id);
		if (!$p) {
			return null;
		}

		$text = array();
		$text[] = $p->get_name();
		$text[] = wp_strip_all_tags((string) $p->get_short_description(), true);
		$text[] = wp_strip_all_tags((string) $p->get_description(), true);
		$text[] = 'Price: ' . wp_strip_all_tags((string) wc_price((float) $p->get_price()), true);
		$text[] = 'SKU: ' . (string) $p->get_sku();
		$text[] = 'Stock status: ' . (string) $p->get_stock_status();

		$content = trim(preg_replace('/\s+/', ' ', implode("\n", array_filter($text))));
		if ('' === $content) {
			return null;
		}

		return array(
			'source_type' => 'product',
			'source_id' => $product_id,
			'lang' => Guru_CB_Lang::normalize(get_locale()),
			'title' => $p->get_name(),
			'url' => get_permalink($product_id),
			'text' => $content,
			'updated_at' => gmdate('Y-m-d H:i:s'),
		);
	}

	public function extract_pdf_attachment(int $attachment_id, array $settings): ?array {
		$post = get_post($attachment_id);
		if (!$post || 'attachment' !== $post->post_type) {
			return null;
		}

		$mime = (string) get_post_mime_type($attachment_id);
		if ('application/pdf' !== $mime) {
			return null;
		}

		$file = get_attached_file($attachment_id);
		if (!is_string($file) || '' === $file) {
			return null;
		}

		$pdf = new Guru_CB_PDF_Service();
		$text = $pdf->extract_pdf_text($file);
		if ('' === $text) {
			return null;
		}

		$url = wp_get_attachment_url($attachment_id);
		return array(
			'source_type' => 'media_pdf',
			'source_id' => $attachment_id,
			'lang' => Guru_CB_Lang::normalize(get_locale()),
			'title' => get_the_title($attachment_id),
			'url' => is_string($url) ? $url : '',
			'text' => $text,
			'updated_at' => gmdate('Y-m-d H:i:s', strtotime($post->post_modified_gmt ?: $post->post_modified)),
		);
	}

	public function extract_post(int $post_id, array $settings): ?array {
		$post = get_post($post_id);
		if (!$post || 'publish' !== $post->post_status) {
			return null;
		}

		$raw_content  = (string) $post->post_content;
		$elementor_ok = false;

		// Try Elementor-specific extraction first.
		$el_text = $this->extract_elementor($post_id);
		if ('' !== $el_text) {
			// Elementor data found: use the extracted plain text directly.
			// Do NOT run apply_filters('the_content') here — Elementor hooks
			// into that filter and will re-render the post, discarding our text.
			$content      = wp_strip_all_tags($el_text, true);
			$elementor_ok = true;
		} else {
			// Standard (non-Elementor) post: apply content filters so
			// shortcodes, Gutenberg blocks, etc. are rendered before stripping.
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
			$content = apply_filters('the_content', $raw_content);
			$content = wp_strip_all_tags($content, true);
		}

		if (!empty($settings['index_include_seo_meta'])) {
			$content = trim($content . "\n" . $this->seo_meta_for_post($post_id));
		}

		if (!empty($settings['index_include_acf'])) {
			$content = trim($content . "\n" . $this->custom_fields_for_post($post_id));
		}

		$content = preg_replace('/\s+/', ' ', (string) $content);
		$content = trim((string) $content);
		if ('' === $content) {
			return null;
		}

		return array(
			'source_type' => $this->post_source_type($post),
			'source_id'   => $post_id,
			'lang'        => Guru_CB_Lang::normalize($this->detect_post_lang($post_id)),
			'title'       => get_the_title($post_id),
			'url'         => get_permalink($post_id),
			'text'        => $content,
			'updated_at'  => gmdate('Y-m-d H:i:s', strtotime($post->post_modified_gmt ?: $post->post_modified)),
		);
	}

	/**
	 * Keys in Elementor widget settings that contain human-readable text.
	 * This targeted list avoids extracting CSS values, icon names, hex colours,
	 * animation names, etc. that pollute the chunk index.
	 */
	private const ELEMENTOR_TEXT_KEYS = array(
		// Core text widgets
		'editor', 'title', 'text', 'content', 'description', 'caption',
		// Heading / sub-heading
		'heading', 'subtitle', 'sub_title', 'sub_heading',
		// Buttons / CTAs
		'button_text', 'link_text', 'cta_text',
		// HTML / shortcode widgets
		'html', 'shortcode',
		// Accordion, tabs, toggle
		'tab_title', 'tab_content', 'accordion_title', 'accordion_content',
		'toggle_title', 'toggle_content',
		// Testimonial / team / person
		'testimonial_content', 'testimonial_name', 'testimonial_job',
		'author_name', 'author_bio', 'job', 'member_description',
		// Counter / stats
		'prefix', 'suffix', 'number',
		// Alert / notice
		'alert_title', 'alert_description',
		// Image box / icon box
		'inner_text', 'description_text',
		// Price / WooCommerce
		'price', 'original_price', 'period',
		// Misc
		'label', 'blockquote_content', 'step_text', 'step_subtitle',
		'field_label', 'placeholder',
	);

	/**
	 * Extract human-readable text from Elementor's stored JSON data.
	 * Returns an empty string if the post has no Elementor data.
	 */
	private function extract_elementor(int $post_id): string {
		$data = get_post_meta($post_id, '_elementor_data', true);
		if (!is_string($data) || '' === $data) {
			return '';
		}

		$decoded = json_decode($data, true);
		if (!is_array($decoded)) {
			return '';
		}

		$texts = array();
		$this->walk_elementor($decoded, $texts);
		return trim(implode("\n", $texts));
	}

	/**
	 * Recursively walk Elementor's nested node structure and collect text from
	 * known text-bearing settings keys.
	 */
	private function walk_elementor(array $nodes, array &$texts): void {
		foreach ($nodes as $node) {
			if (!is_array($node)) {
				continue;
			}

			// Extract text from this node's settings.
			if (isset($node['settings']) && is_array($node['settings'])) {
				foreach (self::ELEMENTOR_TEXT_KEYS as $key) {
					if (!isset($node['settings'][$key])) {
						continue;
					}
					$val = $node['settings'][$key];
					if (is_string($val) && '' !== trim($val)) {
						// Strip HTML tags that come from the rich-text editor widget.
						$plain = wp_strip_all_tags($val, true);
						$plain = trim($plain);
						if ('' !== $plain) {
							$texts[] = $plain;
						}
					} elseif (is_array($val)) {
						// Repeater field (e.g. tabs, slides).
						foreach ($val as $item) {
							if (is_array($item)) {
								$this->walk_elementor(array(array('settings' => $item, 'elements' => array())), $texts);
							}
						}
					}
				}
			}

			// Recurse into child elements.
			if (!empty($node['elements']) && is_array($node['elements'])) {
				$this->walk_elementor($node['elements'], $texts);
			}
		}
	}

	private function detect_post_lang(int $post_id): string {
		if (function_exists('pll_get_post_language')) {
			$lang = pll_get_post_language($post_id);
			return is_string($lang) && '' !== $lang ? $lang : get_locale();
		}

		if (defined('ICL_LANGUAGE_CODE')) {
			return (string) ICL_LANGUAGE_CODE;
		}

		return get_locale();
	}

	private function post_source_type(WP_Post $post): string {
		$type = (string) $post->post_type;
		if ('post' === $type || 'page' === $type) {
			return $type;
		}
		return 'cpt:' . $type;
	}

	private function seo_meta_for_post(int $post_id): string {
		$bits = array();
		$yoast_desc = get_post_meta($post_id, '_yoast_wpseo_metadesc', true);
		$rankmath_desc = get_post_meta($post_id, 'rank_math_description', true);
		$desc = is_string($yoast_desc) && '' !== trim($yoast_desc) ? $yoast_desc : (is_string($rankmath_desc) ? $rankmath_desc : '');
		if (is_string($desc) && '' !== trim($desc)) {
			$bits[] = 'SEO Description: ' . $desc;
		}
		return implode("\n", $bits);
	}

	/**
	 * Keys to skip in generic custom field extraction (internal or handled elsewhere).
	 */
	private const SKIP_META_KEYS = array(
		'_yoast_wpseo_metadesc', 'rank_math_description', '_elementor_data',
		'_elementor_edit_mode', '_elementor_template_type', '_elementor_version'
	);

	/**
	 * Extract content from custom fields (ACF, JetEngine, etc.).
	 */
	private function custom_fields_for_post(int $post_id): string {
		$parts = array();

		// 1. Try ACF specifically if available (provides cleaner labels).
		if (function_exists('get_field_objects')) {
			$fields = get_field_objects($post_id);
			if (is_array($fields)) {
				foreach ($fields as $f) {
					$label = (string) ($f['label'] ?? '');
					$v = $f['value'] ?? null;
					if (is_string($v) && '' !== trim($v)) {
						$parts[] = $label ? ($label . ': ' . $v) : $v;
					}
				}
			}
		}

		// 2. Generic fallback for JetEngine and others (standard post meta).
		// We iterate over all meta keys. If it doesn't start with an underscore, 
		// it's usually a user-defined custom field.
		$all_meta = get_post_meta($post_id);
		if (is_array($all_meta)) {
			foreach ($all_meta as $key => $values) {
				// Skip internal WP fields and common noise, unless they represent event/date data.
				if (str_starts_with($key, '_')) {
					$low_key = strtolower($key);
					$is_date_meta = str_contains($low_key, 'date') || str_contains($low_key, 'event') || str_contains($low_key, 'time') || str_contains($low_key, 'start') || str_contains($low_key, 'end');
					if (!$is_date_meta) {
						continue;
					}
				}
				if (in_array($key, self::SKIP_META_KEYS, true)) {
					continue;
				}

				foreach ($values as $v) {
					if (!is_string($v) || '' === trim($v)) {
						continue;
					}
					// Skip likely binary or JSON data.
					if (is_serialized($v) || str_starts_with($v, '{') || str_starts_with($v, '[')) {
						continue;
					}

					$clean = trim(wp_strip_all_tags($v, true));
					if ('' !== $clean) {
						// Format: "Field Name: Content" (prettify key)
						$label = str_replace(array('_', '-'), ' ', $key);
						$label = ucwords($label);
						$parts[] = $label . ': ' . $clean;
					}
				}
			}
		}

		return implode("\n", array_unique($parts));
	}
}
