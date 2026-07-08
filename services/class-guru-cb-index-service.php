<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
class Guru_CB_Index_Service {
	private const OPT_STATE = 'guru_cb_index_state';
	private const OPT_QUEUE = 'guru_cb_index_queue';

	// -------------------------------------------------------------------------
	// Public API
	// -------------------------------------------------------------------------

	public static function init( array $settings ): array {
		self::ensure_options();

		$crawler = new Guru_CB_Crawler_Service();
		$queue   = array(
			'posts'    => array_values( $crawler->list_post_ids( $settings ) ),
			'terms'    => array_values( $crawler->list_term_ids( $settings ) ),
			'menus'    => ! empty( $settings['index_include_menus'] )
				? array_values( $crawler->list_menu_ids() ) : array(),
			'products' => ! empty( $settings['index_include_products'] )
				? array_values( $crawler->list_product_ids() ) : array(),
			'pdfs'     => ! empty( $settings['index_include_pdfs'] )
				? array_values( $crawler->list_pdf_attachment_ids() ) : array(),
		);

		$total = array_sum( array_map( 'count', $queue ) );

		$state = array(
			'running'        => $total > 0,
			'started_at'     => gmdate( 'Y-m-d H:i:s' ),
			'finished_at'    => null,
			'stopped_at'     => null,
			'stopped_by'     => null,
			'total'          => (int) $total,
			'done'           => 0,
			'skipped_empty'  => 0,
			'skipped_embed'  => 0,
			'chunks_indexed' => 0,
			'last_error'     => '',
			'cursor'         => array(
				'posts'    => 0,
				'terms'    => 0,
				'menus'    => 0,
				'products' => 0,
				'pdfs'     => 0,
			),
		);

		update_option( self::OPT_QUEUE, $queue, false );
		update_option( self::OPT_STATE, $state, false );

		return self::status();
	}

	public static function reset(): array {
		update_option( self::OPT_STATE, array(), false );
		update_option( self::OPT_QUEUE, array(), false );
		return self::status();
	}

	public static function wipe_and_reindex( array $settings ): array {
		global $wpdb;
		$store = new Guru_CB_MySQL_Vector_Store();
		$store->truncate_all();
		update_option( 'guru_cb_index_skips', array(), false );
		$guru_cb_skips = Guru_CB_DB::table( 'skips' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$wpdb->query( "TRUNCATE TABLE {$guru_cb_skips}" );
		
		return self::init( $settings );
	}

	/**
	 * Resume a previously started (but stopped/paused) indexing run without
	 * rebuilding the queue. If nothing is in the queue, falls back to init().
	 */
	public static function resume( array $settings ): array {
		self::ensure_options();
		$state = get_option( self::OPT_STATE, array() );
		$queue = get_option( self::OPT_QUEUE, array() );

		// Nothing to resume — start fresh.
		if ( ! is_array( $queue ) || ! is_array( $state ) || empty( $state['total'] ) ) {
			return self::init( $settings );
		}

		// Already fully done — start fresh.
		$done  = (int) ( $state['done']  ?? 0 );
		$total = (int) ( $state['total'] ?? 0 );
		if ( $done >= $total ) {
			return self::init( $settings );
		}

		// Resume: flip running back on, clear the stop marker.
		$state['running']     = true;
		$state['stopped_at']  = null;
		$state['stopped_by']  = null;
		$state['finished_at'] = null;
		$state['last_error']  = '';
		update_option( self::OPT_STATE, $state, false );

		return self::status();
	}

	public static function status(): array {
		self::ensure_options();
		$state = get_option( self::OPT_STATE, array() );
		if ( ! is_array( $state ) ) {
			$state = array();
		}
		$total            = (int) ( $state['total'] ?? 0 );
		$done             = (int) ( $state['done']  ?? 0 );
		$percent          = $total > 0 ? (int) floor( ( $done / $total ) * 100 ) : 0;
		$state['percent'] = max( 0, min( 100, $percent ) );
		return $state;
	}

	public static function stop(): array {
		self::ensure_options();
		$state = get_option( self::OPT_STATE, array() );
		if ( ! is_array( $state ) ) {
			$state = array();
		}
		if ( ! empty( $state['running'] ) ) {
			$state['running']     = false;
			$state['stopped_at']  = gmdate( 'Y-m-d H:i:s' );
			$state['finished_at'] = gmdate( 'Y-m-d H:i:s' );
			$state['stopped_by']  = 'user';
			$state['last_error']  = '';
			update_option( self::OPT_STATE, $state, false );
		}
		return self::status();
	}

	// -------------------------------------------------------------------------
	// Batch — called repeatedly by the admin JS pump loop
	// -------------------------------------------------------------------------

	public static function batch( int $limit, array $settings ): array {
		self::ensure_options();
		$limit   = max( 1, min( 50, $limit ) );
		$started = microtime( true );
		$max_sec = 25.0;

		$state = get_option( self::OPT_STATE, array() );
		$queue = get_option( self::OPT_QUEUE, array() );

		if ( ! is_array( $state ) || ! is_array( $queue ) ) {
			return self::init( $settings );
		}
		if ( empty( $state['running'] ) ) {
			return self::status();
		}

		$extractor = new Guru_CB_Extractor_Service();

		for ( $i = 0; $i < $limit; $i++ ) {

			if ( ( microtime( true ) - $started ) >= $max_sec ) {
				break;
			}

			$item = self::next_item( $queue, $state );
			if ( null === $item ) {
				$state['running']     = false;
				$state['finished_at'] = gmdate( 'Y-m-d H:i:s' );
				break;
			}

			$doc = null;
			switch ( $item['type'] ) {
				case 'post':
					$doc = $extractor->extract_post( (int) $item['id'], $settings );
					break;
				case 'term':
					$doc = $extractor->extract_term( (int) $item['term_id'], (string) $item['taxonomy'], $settings );
					break;
				case 'menu':
					$doc = $extractor->extract_menu( (int) $item['id'], $settings );
					break;
				case 'product':
					$doc = $extractor->extract_product( (int) $item['id'], $settings );
					break;
				case 'pdf':
					$doc = $extractor->extract_pdf_attachment( (int) $item['id'], $settings );
					break;
			}

			$state['done'] = (int) ( $state['done'] ?? 0 ) + 1;

			if ( ! $doc ) {
				$state['skipped_empty'] = (int) ( $state['skipped_empty'] ?? 0 ) + 1;
				self::log_skip( $item, 'Empty content (post might be empty or restricted)' );
				continue;
			}

			$r = self::index_doc( $doc, $settings );

			if ( empty( $r['ok'] ) ) {
				$err_msg                = (string) ( $r['error'] ?? 'Unknown embedding error' );
				$state['skipped_embed'] = (int) ( $state['skipped_embed'] ?? 0 ) + 1;
				$state['last_error']    = $err_msg;
				self::log_skip( $item, $err_msg );

				if ( self::is_fatal_api_error( $err_msg ) ) {
					$state['running']     = false;
					$state['finished_at'] = gmdate( 'Y-m-d H:i:s' );
					// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
					error_log( 'Guru ChatBot: Fatal API error — ' . $err_msg );
					break;
				}

				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
				error_log( 'Guru ChatBot: Embed skip ' .
					( $doc['source_type'] ?? '' ) . ':' . ( $doc['source_id'] ?? '' ) .
					' — ' . $err_msg );
				continue;
			}

			$state['chunks_indexed'] = (int) ( $state['chunks_indexed'] ?? 0 ) + (int) ( $r['chunks'] ?? 0 );

			// Slow down for Gemini free tier (approx 15-20 RPM limit)
			if ( 'gemini' === ( $settings['embedding_provider'] ?? $settings['provider'] ?? 'openai' ) ) {
				sleep( 3 );
			}
		}

		update_option( self::OPT_QUEUE, $queue, false );
		update_option( self::OPT_STATE, $state, false );

		return self::status();
	}

	// -------------------------------------------------------------------------
	// Index a single document: chunk → embed → store
	// -------------------------------------------------------------------------

	public static function index_doc( array $doc, array $settings ): array {
		$chunker = new Guru_CB_Chunking_Service();
		$meta    = array(
			'content_hash' => hash( 'sha256', (string) $doc['text'] ),
			'source_type'  => (string) $doc['source_type'],
			'source_id'    => (int) $doc['source_id'],
			'lang'         => (string) $doc['lang'],
			'title'        => (string) $doc['title'],
			'url'          => (string) $doc['url'],
			'heading_path' => '',
			'token_count'  => 0,
			'updated_at'   => (string) $doc['updated_at'],
			'chunk_index'  => 0,
		);

		$chunks = $chunker->chunk( (string) $doc['text'], $meta, $settings );
		if ( empty( $chunks ) ) {
			return array( 'ok' => true, 'chunks' => 0 );
		}

		$embed = new Guru_CB_Embedding_Service();
		$texts = array_map( fn( $c ) => (string) $c['chunk_text'], $chunks );
		$emb   = $embed->embed_texts( $texts, $settings );

		if ( ! $emb['ok'] ) {
			$err = (string) ( $emb['error'] ?? 'Embedding API call failed' );
			Guru_CB_Analytics_Service::event( 'error', array(
				'where' => 'embed',
				'error' => $err,
				'doc'   => ( $doc['source_type'] ?? '' ) . ':' . ( $doc['source_id'] ?? '' ),
			) );
			return array( 'ok' => false, 'error' => $err, 'chunks' => 0 );
		}

		$provider = (string) ( $emb['provider'] ?? ( $settings['embedding_provider'] ?? ( $settings['provider'] ?? 'openai' ) ) );
		$model    = (string) ( $emb['model'] ?? '' );

		$store = new Guru_CB_MySQL_Vector_Store();
		$store->delete_source( (string) $doc['source_type'], (int) $doc['source_id'] );

		$count = 0;
		foreach ( $chunks as $i => $c ) {
			$c['chunk_index'] = (int) $i;
			$c['token_count'] = max( 0, (int) ceil( strlen( (string) $c['chunk_text'] ) / 4 ) );
			$chunk_id         = $store->insert_chunk( $c );
			if ( $chunk_id <= 0 ) {
				continue;
			}
			$vec = (array) ( $emb['data'][ $i ] ?? array() );
			if ( ! empty( $vec ) ) {
				$store->upsert_embedding( $chunk_id, $provider, $model, $vec );
			}
			$count++;
		}

		return array( 'ok' => true, 'chunks' => $count );
	}

	// -------------------------------------------------------------------------
	// Helpers
	// -------------------------------------------------------------------------

	private static function is_fatal_api_error( string $err ): bool {
		$lower    = strtolower( $err );
		$patterns = array(
			'invalid_api_key', 'incorrect api key', 'no api key',
			"you didn't provide an api key", 'api key not configured',
			'invalid key', 'permission_denied', 'api_key_invalid',
			'authentication', 'unauthorized', '401',
		);
		foreach ( $patterns as $p ) {
			if ( false !== strpos( $lower, $p ) ) {
				return true;
			}
		}
		return false;
	}

	private static function next_item( array $queue, array &$state ): ?array {
		$cursor = is_array( $state['cursor'] ?? null )
			? (array) $state['cursor']
			: array( 'posts' => 0, 'terms' => 0, 'menus' => 0, 'products' => 0, 'pdfs' => 0 );

		$posts = (array) ( $queue['posts'] ?? array() );
		if ( ( $cursor['posts'] ?? 0 ) < count( $posts ) ) {
			$id              = (int) $posts[ (int) $cursor['posts'] ];
			$cursor['posts'] = (int) $cursor['posts'] + 1;
			$state['cursor'] = $cursor;
			return array( 'type' => 'post', 'id' => $id );
		}

		$terms = (array) ( $queue['terms'] ?? array() );
		if ( ( $cursor['terms'] ?? 0 ) < count( $terms ) ) {
			$t               = (array) $terms[ (int) $cursor['terms'] ];
			$cursor['terms'] = (int) $cursor['terms'] + 1;
			$state['cursor'] = $cursor;
			return array( 'type' => 'term', 'term_id' => (int) ( $t['term_id'] ?? 0 ), 'taxonomy' => (string) ( $t['taxonomy'] ?? '' ) );
		}

		$menus = (array) ( $queue['menus'] ?? array() );
		if ( ( $cursor['menus'] ?? 0 ) < count( $menus ) ) {
			$id              = (int) $menus[ (int) $cursor['menus'] ];
			$cursor['menus'] = (int) $cursor['menus'] + 1;
			$state['cursor'] = $cursor;
			return array( 'type' => 'menu', 'id' => $id );
		}

		$products = (array) ( $queue['products'] ?? array() );
		if ( ( $cursor['products'] ?? 0 ) < count( $products ) ) {
			$id                 = (int) $products[ (int) $cursor['products'] ];
			$cursor['products'] = (int) $cursor['products'] + 1;
			$state['cursor']    = $cursor;
			return array( 'type' => 'product', 'id' => $id );
		}

		$pdfs = (array) ( $queue['pdfs'] ?? array() );
		if ( ( $cursor['pdfs'] ?? 0 ) < count( $pdfs ) ) {
			$id              = (int) $pdfs[ (int) $cursor['pdfs'] ];
			$cursor['pdfs']  = (int) $cursor['pdfs'] + 1;
			$state['cursor'] = $cursor;
			return array( 'type' => 'pdf', 'id' => $id );
		}

		$state['cursor'] = $cursor;
		return null;
	}

	private static function ensure_options(): void {
		if ( false === get_option( self::OPT_STATE, false ) ) {
			add_option( self::OPT_STATE, array(), '', 'no' );
		}
		if ( false === get_option( self::OPT_QUEUE, false ) ) {
			add_option( self::OPT_QUEUE, array(), '', 'no' );
		}
	}

	private static function log_skip( array $item, string $reason ): void {
		global $wpdb;
		$table = Guru_CB_DB::table( 'skips' );

		$type    = (string) ( $item['type'] ?? 'unknown' );
		$id      = (int)    ( $item['id']   ?? $item['term_id'] ?? 0 );
		$tax     = (string) ( $item['taxonomy'] ?? '' );
		$title   = '';

		if ( 'post' === $type || 'pdf' === $type || 'product' === $type || 'menu' === $type ) {
			$title = get_the_title( $id );
		} elseif ( 'term' === $type ) {
			$t = get_term( $id, $tax );
			$title = $t ? $t->name : '';
		}

		if ( empty( $title ) ) {
			$title = 'ID ' . $id;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->replace( $table, array(
			'source_type' => $type,
			'source_id'   => $id,
			'taxonomy'    => $tax,
			'title'       => $title,
			'reason'      => $reason,
			'created_at'  => current_time( 'mysql' ),
		) );
	}

	public static function get_skips( int $page = 1, int $per_page = 20 ): array {
		global $wpdb;
		$table = Guru_CB_DB::table( 'skips' );
		$offset = ( $page - 1 ) * $per_page;

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$items = $wpdb->get_results( $wpdb->prepare(
			"SELECT * FROM {$table} ORDER BY created_at DESC LIMIT %d, %d",
			$offset,
			$per_page
		), ARRAY_A );
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter

		foreach ( $items as &$item ) {
			$item['edit_url'] = '';
			$type = $item['source_type'];
			$id   = (int) $item['source_id'];
			$tax  = $item['taxonomy'];

			if ( 'post' === $type || 'pdf' === $type || 'product' === $type ) {
				$item['edit_url'] = get_edit_post_link( $id, 'raw' );
			} elseif ( 'term' === $type ) {
				$item['edit_url'] = get_edit_term_link( $id, $tax, 'raw' );
			}
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );

		return array(
			'items'    => $items,
			'total'    => $total,
			'page'     => $page,
			'per_page' => $per_page,
			'pages'    => (int) ceil( $total / $per_page ),
		);
	}

	public static function clear_skips(): void {
		global $wpdb;
		$guru_cb_skips = Guru_CB_DB::table( 'skips' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$wpdb->query( "TRUNCATE TABLE {$guru_cb_skips}" );
		update_option( 'guru_cb_index_skips', array(), false );
	}

	public static function reindex_skip( int $id, array $settings ): array {
		global $wpdb;
		$table = Guru_CB_DB::table( 'skips' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$skip  = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A );

		if ( ! $skip ) {
			return array( 'ok' => false, 'error' => 'Skip entry not found' );
		}

		$item = array(
			'type'     => $skip['source_type'],
			'id'       => (int) $skip['source_id'],
			'term_id'  => (int) $skip['source_id'],
			'taxonomy' => $skip['taxonomy'],
		);

		// Manually process this one item
		$extractor = new Guru_CB_Extractor_Service();
		$doc = null;

		switch ( $item['type'] ) {
			case 'post':
				$doc = $extractor->extract_post( $item['id'], $settings );
				break;
			case 'term':
				$doc = $extractor->extract_term( $item['id'], $item['taxonomy'], $settings );
				break;
			case 'menu':
				$doc = $extractor->extract_menu( $item['id'], $settings );
				break;
			case 'product':
				$doc = $extractor->extract_product( $item['id'], $settings );
				break;
			case 'pdf':
				$doc = $extractor->extract_pdf_attachment( $item['id'], $settings );
				break;
		}

		if ( ! $doc ) {
			return array( 'ok' => false, 'error' => 'Skipped: content is still empty or restricted' );
		}

		$r = self::index_doc( $doc, $settings );
		if ( ! empty( $r['ok'] ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->delete( $table, array( 'id' => $id ) );
			return array( 'ok' => true );
		}

		return $r;
	}
}
