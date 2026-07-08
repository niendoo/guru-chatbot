<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
class Guru_CB_Retrieval_Service {
	private Guru_CB_MySQL_Vector_Store $store;
	private Guru_CB_Embedding_Service $embeddings;

	public function __construct() {
		$this->store = new Guru_CB_MySQL_Vector_Store();
		$this->embeddings = new Guru_CB_Embedding_Service();
	}

	public function retrieve(string $query, string $lang, array $settings, array $history = array()): array {
		$lang = Guru_CB_Lang::normalize($lang);

		// Context extraction from history to support relative/conversational time intents
		$prev_user_query = '';
		if (!empty($history) && is_array($history)) {
			for ($i = count($history) - 1; $i >= 0; $i--) {
				if (isset($history[$i]['role']) && $history[$i]['role'] === 'user') {
					$prev_user_query = trim((string) $history[$i]['content']);
					break;
				}
			}
		}
		$pool = max(10, (int) ($settings['candidate_pool'] ?? 100));
		$k = max(1, (int) ($settings['context_top_k'] ?? 12));

		$is_product_intent = (bool) preg_match('/\b(price|cost|buy|purchase|shipping|stock|availability|sku)\b/i', $query);

		$candidates = array();
		if ($is_product_intent && class_exists('WooCommerce')) {
			$candidates = $this->store->keyword_candidates($query, $lang, min($pool, 80), 'product');
		}

		if (count($candidates) < $pool) {
			$more = $this->store->keyword_candidates($query, $lang, $pool, null);
			$seen = array();
			foreach ($candidates as $c) {
				$seen[(int) $c['id']] = true;
			}
			foreach ($more as $m) {
				$id = (int) $m['id'];
				if (!isset($seen[$id])) {
					$candidates[] = $m;
					$seen[$id] = true;
				}
				if (count($candidates) >= $pool) {
					break;
				}
			}
		}

		// ---- Candidate Injection for Event Queries ----
		// If query implies events/activities, inject relevant post CPTs, categories, or titles
		// into candidates so they are guaranteed to be evaluated by semantic search.
		$is_event_intent = (bool) preg_match('/\b(weekend|today|tomorrow|next week|this month|upcoming|event|events|activities|fun|kids|things to do|following month|month after|following week)\b/i', $query);
		if ($is_event_intent) {
			global $wpdb;
			$posts_table = $wpdb->posts;
			$rel_table = $wpdb->prefix . 'term_relationships';
			$tax_table = $wpdb->prefix . 'term_taxonomy';
			$terms_table = $wpdb->prefix . 'terms';

			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$event_post_ids = $wpdb->get_col( $wpdb->prepare( "
				SELECT DISTINCT p.ID 
				FROM {$posts_table} p
				LEFT JOIN {$rel_table} tr ON p.ID = tr.object_id
				LEFT JOIN {$tax_table} tt ON tr.term_taxonomy_id = tt.term_taxonomy_id
				LEFT JOIN {$terms_table} t ON tt.term_id = t.term_id
				LEFT JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id
				WHERE p.post_status = 'publish'
				  AND p.post_type NOT IN ('attachment', 'revision', 'nav_menu_item', 'custom_css', 'customize_changeset', 'oembed_cache', 'user_request', 'wp_block', 'wp_template', 'wp_template_part', 'wp_global_styles', 'wp_navigation', 'product', 'shop_order', 'shop_coupon', 'acf-field-group', 'acf-field', 'elementor_library', 'elementor_font', 'envato_tk_import', 'resource', 'e-landing-page')
				  AND (
				    p.post_type IN ('tribe_events', 'mec-events', 'event', 'events', 'ajde_events', 'espresso_events', 'activity', 'activities')
				    OR pm.meta_key IN ('_event_start_date', '_EventStartDate', 'event_start_date', 'event_date', 'start_date', 'date', '_event_date', 'event-date')
				    OR (t.slug LIKE %s OR t.slug LIKE %s OR t.slug LIKE %s OR t.slug LIKE %s OR t.slug LIKE %s OR t.slug LIKE %s OR t.slug LIKE %s)
				    OR (p.post_title LIKE %s OR p.post_title LIKE %s OR p.post_title LIKE %s OR p.post_title LIKE %s OR p.post_title LIKE %s OR p.post_title LIKE %s)
				  )
				ORDER BY p.ID DESC
				LIMIT %d",
				'%' . $wpdb->esc_like( 'event' ) . '%',
				'%' . $wpdb->esc_like( 'activity' ) . '%',
				'%' . $wpdb->esc_like( 'camp' ) . '%',
				'%' . $wpdb->esc_like( 'show' ) . '%',
				'%' . $wpdb->esc_like( 'weekend' ) . '%',
				'%' . $wpdb->esc_like( 'happen' ) . '%',
				'%' . $wpdb->esc_like( 'whats-on' ) . '%',
				'%' . $wpdb->esc_like( 'event' ) . '%',
				'%' . $wpdb->esc_like( 'camp' ) . '%',
				'%' . $wpdb->esc_like( 'festival' ) . '%',
				'%' . $wpdb->esc_like( 'weekend' ) . '%',
				'%' . $wpdb->esc_like( 'activity' ) . '%',
				'%' . $wpdb->esc_like( 'activities' ) . '%',
				100
			) );
			// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter

			if (!empty($event_post_ids)) {
				$placeholders = implode(',', array_fill(0, count($event_post_ids), '%d'));
				$chunks_table = Guru_CB_DB::table('chunks');
				// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
				// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
				$recent_chunks = $wpdb->get_results($wpdb->prepare(
					"SELECT id, title, url, chunk_text, source_type, source_id, lang, updated_at FROM {$chunks_table} WHERE (source_type LIKE %s OR source_type = 'post') AND source_id IN ({$placeholders})",
					array_merge( array( $wpdb->esc_like( 'cpt:' ) . '%' ), $event_post_ids )
				), ARRAY_A);
				// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
				if (is_array($recent_chunks) && !empty($recent_chunks)) {
					$candidates = array_merge($candidates, $recent_chunks);
				}
			}
		}

		if (!empty($candidates)) {
			// Deduplicate candidates
			$seen = array();
			$unique = array();
			foreach ($candidates as $c) {
				$cid = (int) $c['id'];
				if (!isset($seen[$cid])) {
					$seen[$cid] = true;
					$unique[] = $c;
				}
			}
			$candidates = $unique;
		}

		if (empty($candidates) && '' !== $lang) {
			$candidates = $this->store->keyword_candidates($query, null, $pool, null);
		}

		$chunk_ids = array_map(fn($r) => (int) $r['id'], $candidates);

		// Fetch post dates & event dates from postmeta for temporal boosting
		$post_dates = array();
		$post_ids = array();
		foreach ($candidates as $c) {
			if ($c['source_type'] === 'post' || str_starts_with($c['source_type'], 'cpt:')) {
				$post_ids[] = (int) $c['source_id'];
			}
		}
		if (!empty($post_ids)) {
			global $wpdb;
			$unique_ids = array_unique($post_ids);
			$placeholders = implode(',', array_fill(0, count($unique_ids), '%d'));
			
			// Get standard post creation/publication dates
			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
			// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
			$dates = $wpdb->get_results($wpdb->prepare("SELECT ID, post_date FROM {$wpdb->posts} WHERE ID IN ({$placeholders})", $unique_ids), ARRAY_A);
			if (is_array($dates)) {
				foreach ($dates as $d) {
					$post_dates[(int) $d['ID']] = $d['post_date'];
				}
			}

			$is_explicit_event = array();
			foreach ($candidates as $c) {
				$pid = (int) $c['source_id'];
				if (str_contains($c['source_type'], 'tribe_events') || str_contains($c['source_type'], 'event')) {
					$is_explicit_event[$pid] = true;
				}
			}

			// Override with actual event dates from postmeta if present (fully dynamic date & Unix timestamp parser)
			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
			// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
			$meta_dates = $wpdb->get_results($wpdb->prepare("
				SELECT post_id, meta_key, meta_value 
				FROM {$wpdb->postmeta} 
				WHERE post_id IN ({$placeholders})
				  AND (
				    meta_key LIKE %s 
				    OR meta_key LIKE %s 
				    OR meta_key LIKE %s 
				    OR meta_key LIKE %s
				  )
			", array_merge( $unique_ids, array(
				'%' . $wpdb->esc_like( 'date' ) . '%',
				'%' . $wpdb->esc_like( 'start' ) . '%',
				'%' . $wpdb->esc_like( 'event' ) . '%',
				'%' . $wpdb->esc_like( 'time' ) . '%',
			) )), ARRAY_A);
			// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
			if (is_array($meta_dates)) {
				foreach ($meta_dates as $md) {
					$val = trim((string) $md['meta_value']);
					if ('' === $val || strlen($val) < 4) {
						continue;
					}

					$timestamp = false;
					if (is_numeric($val) && (int)$val > 1000000000 && (int)$val < 2000000000) {
						$timestamp = (int)$val;
					} else {
						$timestamp = strtotime($val);
					}

					if ($timestamp !== false && $timestamp > 0) {
						$pid = (int) $md['post_id'];
						$date_str = gmdate('Y-m-d H:i:s', $timestamp);
						$key_lower = strtolower($md['meta_key']);
						$is_start = str_contains($key_lower, 'start') || str_contains($key_lower, 'from') || str_contains($key_lower, 'event_date') || str_contains($key_lower, 'eventdate');

						if (!isset($post_dates[$pid]) || $is_start) {
							$post_dates[$pid] = $date_str;
							if ($is_start || str_contains($key_lower, 'date') || str_contains($key_lower, 'time')) {
								$is_explicit_event[$pid] = true;
							}
						}
					}
				}
			}
		}

		// ---- Query embedding with 10-min transient cache ----
		// Identical questions skip the API round-trip entirely.
		$cache_key = 'guru_cb_qemb_' . md5( $query . '|' . ($settings['embedding_model_openai'] ?? '') );
		$qv        = get_transient( $cache_key );
		if ( false === $qv || ! is_array( $qv ) || empty( $qv['ok'] ) ) {
			$qv = $this->embeddings->embed_query( $query, $settings );
			if ( $qv['ok'] ) {
				set_transient( $cache_key, $qv, 10 * MINUTE_IN_SECONDS );
			}
		}
		if (!$qv['ok']) {

			return array('ok' => false, 'error' => (string) $qv['error'], 'chunks' => array());
		}

		$provider = (string) ($qv['provider'] ?? '');
		$model = (string) ($qv['model'] ?? '');

		$vec_rows = $this->store->embeddings_for_chunk_ids($chunk_ids, $provider, $model);
		$map = array();
		foreach ($vec_rows as $vr) {
			$map[(int) $vr['chunk_id']] = array('dims' => (int) $vr['dims'], 'blob' => $vr['embedding']);
		}

		// ---- Deterministic Temporal Intent Parser ----
		$target_start = null;
		$target_end = null;

		if (preg_match('/\b(following month|month after)\b/i', $query)) {
			$months_offset = 2;
			if (!empty($prev_user_query) && preg_match('/\bthis month\b/i', $prev_user_query)) {
				$months_offset = 1;
			}
			$target_start = strtotime("first day of +{$months_offset} month 00:00:00");
			$target_end = strtotime("last day of +{$months_offset} month 23:59:59");
		} elseif (preg_match('/\bnext month\b/i', $query)) {
			$target_start = strtotime('first day of next month 00:00:00');
			$target_end = strtotime('last day of next month 23:59:59');
		} elseif (preg_match('/\bthis weekend\b/i', $query)) {
			$target_start = strtotime('friday this week 00:00:00');
			$target_end = strtotime('sunday this week 23:59:59');
		} elseif (preg_match('/\bnext weekend\b/i', $query)) {
			$target_start = strtotime('friday next week 00:00:00');
			$target_end = strtotime('sunday next week 23:59:59');
		} elseif (preg_match('/\bthis month\b/i', $query)) {
			$target_start = strtotime('first day of this month 00:00:00');
			$target_end = strtotime('last day of this month 23:59:59');
		} elseif (preg_match('/\btoday\b/i', $query)) {
			$target_start = strtotime('today 00:00:00');
			$target_end = strtotime('today 23:59:59');
		} elseif (preg_match('/\btomorrow\b/i', $query)) {
			$target_start = strtotime('tomorrow 00:00:00');
			$target_end = strtotime('tomorrow 23:59:59');
		} else {
			// Explicit Month Detection
			$months_map = array(
				'january' => 1, 'february' => 2, 'march' => 3, 'april' => 4, 'may' => 5, 'june' => 6,
				'july' => 7, 'august' => 8, 'september' => 9, 'october' => 10, 'november' => 11, 'december' => 12,
				'jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'jun' => 6, 'jul' => 7, 'aug' => 8, 'sep' => 9, 'oct' => 10, 'nov' => 11, 'dec' => 12
			);
			foreach ($months_map as $m_name => $m_num) {
				if (preg_match('/\b' . $m_name . '\b/i', $query)) {
					$current_year = (int) gmdate('Y');
					$current_month = (int) gmdate('n');
					$target_year = $current_year;
					if ($m_num < $current_month) {
						$target_year++;
					}
					$target_start = strtotime("{$target_year}-{$m_num}-01 00:00:00");
					$target_end = strtotime("last day of {$target_year}-{$m_num} 23:59:59");
					break;
				}
			}
		}

		$scored = array();
		$q_dims = count((array) ($qv['data'] ?? array()));
		foreach ($candidates as $c) {
			$id = (int) $c['id'];
			if (!isset($map[$id])) {
				continue;
			}
			if ($q_dims <= 0 || (int) $map[$id]['dims'] !== $q_dims) {
				continue;
			}
			$v = Guru_CB_Vector_Math::unpack_f32((string) $map[$id]['blob'], (int) $map[$id]['dims']);
			$score = Guru_CB_Vector_Math::dot($qv['data'], $v);

			// Temporal Relevance Boosting & Hard Range Filtering
			if (isset($post_dates[(int)$c['source_id']])) {
				$pid = (int)$c['source_id'];
				$date = strtotime($post_dates[$pid]);
				if ($date !== false) {
					$days_old = (time() - $date) / 86400;
					$is_event = !empty($is_explicit_event[$pid]);

					if ($is_event) {
						// 1. Hard Past Event Penalty
						if ($days_old > 1) {
							$score -= 0.5; // Strictly drops the candidate below confidence thresholds
						} else {
							// 2. Strict Range/Timeframe Penalty
							if ($target_start !== null && $target_end !== null) {
								if ($date < $target_start || $date > $target_end) {
									$score -= 0.4; // Out of requested timeframe!
								} else {
									$score += 0.15; // In requested timeframe!
								}
							} else {
								// Standard future events boost
								if ($days_old < 0) {
									$score += 0.12;
								} else {
									$score += 0.08;
								}
							}
						}
					} else {
						// For evergreen posts/pages: use standard temporal decay
						if ($days_old < 0) {
							$score += 0.04;
						} elseif ($days_old <= 14) {
							$score += 0.03;
						} elseif ($days_old <= 60) {
							$score += 0.01;
						} elseif ($days_old > 365) {
							$score -= 0.03; // Penalize very old content
						}
					}
				}
			}

			$c['sim'] = $score;
			$scored[] = $c;
		}

		usort($scored, fn($a, $b) => ($b['sim'] <=> $a['sim']));
		$top = array_slice($scored, 0, $k);

		return array('ok' => true, 'error' => null, 'chunks' => $top, 'provider' => $provider, 'model' => $model);
	}
}
