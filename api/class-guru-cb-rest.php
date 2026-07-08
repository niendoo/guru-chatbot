<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
class Guru_CB_REST {
	public static function register(): void {
		add_action('rest_api_init', array(__CLASS__, 'routes'));
		// SSE stream runs outside WP REST so we control response headers ourselves.
		add_action('wp_ajax_nopriv_guru_cb_stream', array(__CLASS__, 'chat_stream_ajax'));
		add_action('wp_ajax_guru_cb_stream', array(__CLASS__, 'chat_stream_ajax'));
		add_action('wp_ajax_nopriv_guru_cb_nonce', array(__CLASS__, 'get_nonce_ajax'));
		add_action('wp_ajax_guru_cb_nonce', array(__CLASS__, 'get_nonce_ajax'));
	}

	public static function routes(): void {
		register_rest_route('guru-chatbot/v1', '/chat', array(
			'methods'             => 'POST',
			'permission_callback' => '__return_true',
			'callback'            => array(__CLASS__, 'chat'),
		));

		register_rest_route('guru-chatbot/v1', '/index/start', array(
			'methods'             => 'POST',
			'permission_callback' => array(__CLASS__, 'can_manage'),
			'callback'            => array(__CLASS__, 'index_start'),
		));

		register_rest_route('guru-chatbot/v1', '/index/batch', array(
			'methods'             => 'POST',
			'permission_callback' => array(__CLASS__, 'can_manage'),
			'callback'            => array(__CLASS__, 'index_batch'),
		));

		register_rest_route('guru-chatbot/v1', '/index/status', array(
			'methods'             => 'GET',
			'permission_callback' => array(__CLASS__, 'can_manage'),
			'callback'            => array(__CLASS__, 'index_status'),
		));

		register_rest_route('guru-chatbot/v1', '/index/stop', array(
			'methods'             => 'POST',
			'permission_callback' => array(__CLASS__, 'can_manage'),
			'callback'            => array(__CLASS__, 'index_stop'),
		));

		register_rest_route('guru-chatbot/v1', '/index/reset', array(
			'methods'             => 'POST',
			'permission_callback' => array(__CLASS__, 'can_manage'),
			'callback'            => array(__CLASS__, 'index_reset'),
		));

		register_rest_route('guru-chatbot/v1', '/index/resume', array(
			'methods'             => 'POST',
			'permission_callback' => array(__CLASS__, 'can_manage'),
			'callback'            => array(__CLASS__, 'index_resume'),
		));
 
		register_rest_route('guru-chatbot/v1', '/index/reindex', array(
			'methods'             => 'POST',
			'permission_callback' => array(__CLASS__, 'can_manage'),
			'callback'            => array(__CLASS__, 'index_reindex'),
		));

		register_rest_route('guru-chatbot/v1', '/index/clear-skips', array(
			'methods'             => 'POST',
			'permission_callback' => array(__CLASS__, 'can_manage'),
			'callback'            => array(__CLASS__, 'index_clear_skips'),
		));

		register_rest_route('guru-chatbot/v1', '/index/skips', array(
			'methods'             => 'GET',
			'permission_callback' => array(__CLASS__, 'can_manage'),
			'callback'            => array(__CLASS__, 'index_get_skips'),
		));

		register_rest_route('guru-chatbot/v1', '/index/reindex-skip', array(
			'methods'             => 'POST',
			'permission_callback' => array(__CLASS__, 'can_manage'),
			'callback'            => array(__CLASS__, 'index_reindex_skip'),
		));

		register_rest_route('guru-chatbot/v1', '/diagnose', array(
			'methods'             => 'GET',
			'permission_callback' => array(__CLASS__, 'can_manage'),
			'callback'            => array(__CLASS__, 'diagnose'),
		));

		register_rest_route('guru-chatbot/v1', '/health', array(
			'methods'             => 'GET',
			'permission_callback' => array(__CLASS__, 'can_manage'),
			'callback'            => array(__CLASS__, 'health'),
		));
	}

	public static function can_manage(): bool {
		return current_user_can('manage_options');
	}

	public static function index_start(WP_REST_Request $req): WP_REST_Response {
		Guru_CB_Analytics_Service::event('index', array('action' => 'start'));
		$settings = Guru_CB_Settings::get_all();
		$state = Guru_CB_Index_Service::init($settings);
		return new WP_REST_Response(array('ok' => true, 'state' => $state), 200);
	}

	public static function index_batch(WP_REST_Request $req): WP_REST_Response {
		$settings = Guru_CB_Settings::get_all();
		$limit = (int) ($req->get_param('limit') ?? 1);
		$state = Guru_CB_Index_Service::batch($limit, $settings);
		return new WP_REST_Response(array('ok' => true, 'state' => $state), 200);
	}

	public static function index_status(WP_REST_Request $req): WP_REST_Response {
		$state = Guru_CB_Index_Service::status();
		return new WP_REST_Response(array('ok' => true, 'state' => $state), 200);
	}

	public static function index_stop(WP_REST_Request $req): WP_REST_Response {
		$state = Guru_CB_Index_Service::stop();
		Guru_CB_Analytics_Service::event('index', array('action' => 'stop', 'done' => $state['done'] ?? 0, 'total' => $state['total'] ?? 0));
		return new WP_REST_Response(array('ok' => true, 'state' => $state), 200);
	}

	public static function index_reset(WP_REST_Request $req): WP_REST_Response {
		$state = Guru_CB_Index_Service::reset();
		return new WP_REST_Response(array('ok' => true, 'state' => $state), 200);
	}

	public static function index_resume(WP_REST_Request $req): WP_REST_Response {
		$settings = Guru_CB_Settings::get_all();
		$state    = Guru_CB_Index_Service::resume($settings);
		Guru_CB_Analytics_Service::event('index', array('action' => 'resume', 'done' => $state['done'] ?? 0, 'total' => $state['total'] ?? 0));
		return new WP_REST_Response(array('ok' => true, 'state' => $state), 200);
	}

	public static function index_reindex(WP_REST_Request $req): WP_REST_Response {
		Guru_CB_Analytics_Service::event('index', array('action' => 'reindex'));
		$settings = Guru_CB_Settings::get_all();
		$state    = Guru_CB_Index_Service::wipe_and_reindex($settings);
		return new WP_REST_Response(array('ok' => true, 'state' => $state), 200);
	}

	public static function index_clear_skips(WP_REST_Request $req): WP_REST_Response {
		Guru_CB_Index_Service::clear_skips();
		return new WP_REST_Response(array('ok' => true), 200);
	}

	public static function index_get_skips(WP_REST_Request $req): WP_REST_Response {
		$page = (int) ($req->get_param('page') ?? 1);
		$res  = Guru_CB_Index_Service::get_skips($page);
		return new WP_REST_Response(array('ok' => true, 'data' => $res), 200);
	}

	public static function index_reindex_skip(WP_REST_Request $req): WP_REST_Response {
		$id       = (int) $req->get_param('id');
		$settings = Guru_CB_Settings::get_all();
		$res      = Guru_CB_Index_Service::reindex_skip($id, $settings);
		return new WP_REST_Response(array('ok' => $res['ok'], 'error' => $res['error'] ?? null), 200);
	}

	public static function diagnose(WP_REST_Request $req): WP_REST_Response {
		global $wpdb;
		$results  = array();
		$ok_total = true;

		// --- DB Tables ---
		foreach ( array('chunks', 'embeddings', 'conversations', 'messages', 'events') as $suffix ) {
			$tbl    = Guru_CB_DB::table($suffix);
			// Validate table name is strictly our own to prevent injection.
			if ( ! str_contains( $tbl, 'guru_cb_' ) ) continue;

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$exists = (string) $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $tbl));
			$pass   = '' !== $exists;
			if (!$pass) $ok_total = false;
			$results[] = array(
				'check'  => 'DB table: ' . $suffix,
				'ok'     => $pass,
				'detail' => $pass ? 'OK' : 'MISSING',
			);
		}

		// --- Settings ---
		$settings = Guru_CB_Settings::get_all();
		$provider = (string) ($settings['provider'] ?? 'openai');
		$emb_prov = (string) ($settings['embedding_provider'] ?? $provider);

		$results[] = array(
			'check'  => 'Chat provider',
			'ok'     => true,
			'detail' => $provider,
		);
		$results[] = array(
			'check'  => 'Embedding provider',
			'ok'     => true,
			'detail' => $emb_prov,
		);

		// --- API key presence ---
		if ('openai' === $emb_prov) {
			$key     = Guru_CB_Crypto::decrypt((string) ($settings['openai_api_key'] ?? ''));
			$has_key = '' !== $key;
		} else {
			$key     = Guru_CB_Crypto::decrypt((string) ($settings['gemini_api_key'] ?? ''));
			$has_key = '' !== $key;
		}
		if (!$has_key) $ok_total = false;
		$results[] = array(
			'check'  => 'API key (' . $emb_prov . ')',
			'ok'     => $has_key,
			'detail' => $has_key ? 'Set (ends with …' . substr($key, -4) . ')' : 'Not set',
		);

		// --- Live embedding test ---
		if ($has_key) {
			$embed   = new Guru_CB_Embedding_Service();
			$test    = $embed->embed_query('Guru ChatBot connectivity test', $settings);
			$emb_ok  = (bool) ($test['ok'] ?? false);
			if (!$emb_ok) $ok_total = false;
			$results[] = array(
				'check'  => 'Embedding API live test',
				'ok'     => $emb_ok,
				'detail' => $emb_ok
					? 'Success (' . ($test['model'] ?? '') . ')'
					: 'Failed',
			);
		} else {
			$results[] = array(
				'check'  => 'Embedding API live test',
				'ok'     => false,
				'detail' => 'Skipped',
			);
			$ok_total = false;
		}

		// --- Index state ---
		$state     = Guru_CB_Index_Service::status();
		$last_err  = (string) ($state['last_error'] ?? '');
		$results[] = array(
			'check'  => 'Index state',
			'ok'     => '' === $last_err,
			'detail' => '' !== $last_err
				? 'Error recorded'
				: 'OK. Done=' . ($state['done'] ?? 0) . '/' . ($state['total'] ?? 0),
		);

		return new WP_REST_Response(array(
			'ok'      => $ok_total,
			'results' => $results,
		), 200);
	}

	public static function get_nonce_ajax(): void {
		nocache_headers();
		wp_send_json_success(array('nonce' => wp_create_nonce('guru_cb_chat')));
	}

	public static function health(WP_REST_Request $req): WP_REST_Response {
		global $wpdb;
		$chunks_tbl = Guru_CB_DB::table('chunks');
		$emb_tbl    = Guru_CB_DB::table('embeddings');

		// STRICT table name validation for diagnostic queries.
		if ( ! str_contains( $chunks_tbl, 'guru_cb_' ) || ! str_contains( $emb_tbl, 'guru_cb_' ) ) {
			return new WP_REST_Response( array( 'ok' => false ), 403 );
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$count     = (int) $wpdb->get_var("SELECT COUNT(1) FROM {$chunks_tbl}");
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$emb_count = (int) $wpdb->get_var("SELECT COUNT(1) FROM {$emb_tbl}");
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$last      = (string) $wpdb->get_var("SELECT MAX(updated_at) FROM {$chunks_tbl}");
		$state     = Guru_CB_Index_Service::status();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$chunks_exists = (string) $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $chunks_tbl));
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$emb_exists    = (string) $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $emb_tbl));

		return new WP_REST_Response(array(
			'ok' => true,
			'chunks' => $count,
			'embeddings' => $emb_count,
			'last_index' => $last,
			'index_state' => $state,
			'db' => array(
				'chunks_table' => '' !== $chunks_exists,
				'embeddings_table' => '' !== $emb_exists,
				// REMOVED: raw $wpdb->last_error to prevent info disclosure.
			),
		), 200);
	}

	public static function chat(WP_REST_Request $req): WP_REST_Response {
		$settings = Guru_CB_Settings::get_all();

		// --- Nonce verification ---
		$nonce = (string) $req->get_param('_wpnonce');
		if ( ! wp_verify_nonce( $nonce, 'guru_cb_chat' ) ) {
			return new WP_REST_Response( array( 'ok' => false, 'error' => 'Security check failed' ), 403 );
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash
		$raw_ip = isset( $_SERVER['REMOTE_ADDR'] ) ? wp_unslash( $_SERVER['REMOTE_ADDR'] ) : '0.0.0.0';
		$ip = filter_var( $raw_ip, FILTER_VALIDATE_IP ) ? $raw_ip : '0.0.0.0';
		$limit = max(1, (int) ($settings['rate_limit_per_minute'] ?? 20));
		if (!Guru_CB_Rate_Limit::allow('ip:' . $ip, $limit, 60)) {
			return new WP_REST_Response(array('ok' => false, 'error' => 'Rate limit exceeded'), 429);
		}

		if (!empty($settings['turnstile_enabled'])) {
			$token = (string) $req->get_param('turnstile_token');
			if ('' === $token) {
				return new WP_REST_Response(array('ok' => false, 'error' => 'Missing security token'), 400);
			}
			$secret = Guru_CB_Crypto::decrypt((string) ($settings['turnstile_secret'] ?? ''));
			$verify = Guru_CB_HTTP::post_form('https://challenges.cloudflare.com/turnstile/v0/siteverify', array(
				'secret'   => $secret,
				'response' => $token,
				'remoteip' => $ip,
			), 20);
			if (!$verify['ok'] || empty($verify['data']['success'])) {
				return new WP_REST_Response(array('ok' => false, 'error' => 'Security challenge failed'), 403);
			}
		}

		$msg = (string) $req->get_param('message');
		$msg = sanitize_textarea_field( $msg );
		if ('' === trim($msg)) {
			return new WP_REST_Response(array('ok' => false, 'error' => 'Empty message'), 400);
		}

		$lang = (string) $req->get_param('lang');
		if ('' === $lang) {
			$lang = get_locale();
		}
		$lang = Guru_CB_Lang::normalize($lang);

		$session_id = (string) $req->get_param('session_id');
		$session_id = sanitize_key( $session_id );
		if ('' === $session_id) {
			$session_id = wp_generate_uuid4();
		}

		$conv_id = self::upsert_conversation($session_id, $lang, $settings);
		$history = self::get_history($conv_id, 6);
		self::insert_message($conv_id, 'user', $msg, null, null, null, null);

		$chat = new Guru_CB_Chat_Service();
		$res = $chat->answer($msg, $lang, $settings, $history);

		if (!$res['ok']) {
			Guru_CB_Analytics_Service::event('error', array('where' => 'chat', 'error' => (string) $res['error']));
			return new WP_REST_Response(array('ok' => false, 'error' => 'Chat failed'), 500);
		}

		self::insert_message(
			$conv_id,
			'assistant',
			(string) $res['data']['text'],
			wp_json_encode((array) $res['data']['citations']),
			(int) $res['data']['latency_ms'],
			(string) $res['data']['provider'],
			(string) $res['data']['model']
		);

		Guru_CB_Analytics_Service::event('chat', array(
			'provider' => $res['data']['provider'],
			'model' => $res['data']['model'],
			'latency_ms' => $res['data']['latency_ms'],
			'confidence' => $res['data']['confidence'],
		));

		return new WP_REST_Response(array('ok' => true, 'data' => $res['data'], 'session_id' => $session_id), 200);
	}

	/**
	 * SSE streaming handler — registered as wp_ajax / wp_ajax_nopriv.
	 * Uses true OpenAI stream:true so tokens appear as they are generated.
	 * Time-to-first-token: ~300-600ms (retrieval) vs 2-5s (full response wait).
	 */
	public static function chat_stream_ajax(): void {
		// phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged
		@set_time_limit( 0 );
		// Disable any output buffering so bytes reach the browser immediately.
		while ( ob_get_level() > 0 ) {
			@ob_end_clean();
		}

		nocache_headers();
		header( 'Content-Type: text/event-stream; charset=utf-8' );
		header( 'Cache-Control: no-cache, no-transform' );
		header( 'X-Accel-Buffering: no' );  // disable Nginx proxy buffering

		$settings = Guru_CB_Settings::get_all();

		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash
		// --- Rate limiting & IP Sanitization ---
		$raw_ip = isset( $_SERVER['REMOTE_ADDR'] ) ? wp_unslash( $_SERVER['REMOTE_ADDR'] ) : '0.0.0.0';
		$ip = filter_var( $raw_ip, FILTER_VALIDATE_IP ) ? $raw_ip : '0.0.0.0';
		$limit = max( 1, (int) ( $settings['rate_limit_per_minute'] ?? 20 ) );
		if ( ! Guru_CB_Rate_Limit::allow( 'ip:' . $ip, $limit, 60 ) ) {
			self::sse_error( 'Rate limit exceeded' );
		}

		// --- Parse body ---
		$raw  = (string) file_get_contents( 'php://input' );
		$body = json_decode( $raw, true );
		if ( ! is_array( $body ) ) {
			$body = array();
		}

		// --- Turnstile verification ---
		if ( ! empty( $settings['turnstile_enabled'] ) ) {
			$token = (string) ( $body['turnstile_token'] ?? $_POST['turnstile_token'] ?? '' );
			$token = sanitize_text_field( wp_unslash( $token ) );
			if ( '' === $token ) {
				self::sse_error( 'Missing security token' );
			}
			$secret = Guru_CB_Crypto::decrypt( (string) ( $settings['turnstile_secret'] ?? '' ) );
			$verify = Guru_CB_HTTP::post_form( 'https://challenges.cloudflare.com/turnstile/v0/siteverify', array(
				'secret'   => $secret,
				'response' => $token,
				'remoteip' => $ip,
			), 20 );
			if ( ! $verify['ok'] || empty( $verify['data']['success'] ) ) {
				self::sse_error( 'Security challenge failed' );
			}
		}

		$msg = trim( (string) ( $body['message'] ?? $_POST['message'] ?? '' ) );
		$msg = sanitize_textarea_field( wp_unslash( $msg ) );
		$nonce = (string) ( $body['_wpnonce'] ?? $_POST['_wpnonce'] ?? '' );
		$nonce = sanitize_text_field( wp_unslash( $nonce ) );

		if ( ! wp_verify_nonce( $nonce, 'guru_cb_chat' ) ) {
			self::sse_error( 'Security check failed' );
		}

		if ( '' === $msg ) {
			self::sse_error( 'Empty message' );
		}

		$lang = (string) ( $body['lang'] ?? $_POST['lang'] ?? '' );
		$lang = sanitize_text_field( wp_unslash( $lang ) );
		if ( '' === $lang ) {
			$lang = get_locale();
		}
		$lang = Guru_CB_Lang::normalize( $lang );

		$session_id = (string) ( $body['session_id'] ?? $_POST['session_id'] ?? '' );
		$session_id = sanitize_key( wp_unslash( $session_id ) );
		// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash
		if ( '' === $session_id ) {
			$session_id = wp_generate_uuid4();
		}

		$conv_id = self::upsert_conversation( $session_id, $lang, $settings );
		$history = self::get_history( $conv_id, 6 );
		self::insert_message( $conv_id, 'user', $msg, null, null, null, null );

		// --- Retrieval (embed + vector search) ---
		$retrieval  = new Guru_CB_Retrieval_Service();
		$ret        = $retrieval->retrieve( $msg, $lang, $settings, $history );

		if ( ! $ret['ok'] ) {
			Guru_CB_Analytics_Service::event( 'error', array( 'where' => 'stream_retrieval', 'error' => (string) $ret['error'] ) );
			self::sse_error( 'Retrieval failed: ' . (string) $ret['error'] );
		}

		$chunks     = (array) ( $ret['chunks'] ?? array() );
		$confidence = isset( $chunks[0]['sim'] ) ? (float) $chunks[0]['sim'] : 0.0;
		$citations  = array();
		foreach ( $chunks as $i => $c ) {
			$citations[] = array(
				'index' => $i + 1,
				'title' => (string) ( $c['title'] ?? '' ),
				'url'   => (string) ( $c['url']   ?? '' ),
				'sim'   => (float)  ( $c['sim']   ?? 0 ),
			);
		}

		$threshold   = (float) ( $settings['confidence_threshold'] ?? 0.25 );
		$low_context = empty( $chunks ) || ( $confidence < $threshold );
 
		// If confidence is low, replace random chunks with predefined fallback links if available
		if ( $low_context ) {
			$service   = new Guru_CB_Chat_Service();
			$fallbacks = $service->get_fallback_citations( $settings );
			if ( ! empty( $fallbacks ) ) {
				$citations = $fallbacks;
			}
		}

		$prompt      = new Guru_CB_Prompt_Service();
		$messages    = $prompt->build_messages( $msg, $settings, $chunks, $lang, $low_context, $history );

		// --- Stream from OpenAI ---
		$provider_name = (string) ( $settings['provider'] ?? 'openai' );
		$start         = microtime( true );

		if ( 'openai' === $provider_name && function_exists( 'curl_init' ) ) {
			// TRUE streaming — first token reaches the user as soon as OpenAI generates it
			$full_text = '';

			$openai = new Guru_CB_OpenAI_Provider();
			$res    = $openai->stream_chat( $messages, $settings, function ( string $token ) use ( &$full_text ) {
				$full_text .= $token;
				echo "event: token\n";
				echo 'data: ' . wp_json_encode( array( 't' => $token ) ) . "\n\n";
				@flush();
			} );

			$lat  = (int) round( ( microtime( true ) - $start ) * 1000 );
			$text = $res['text'] ?? $full_text;

			if ( ! $res['ok'] || '' === $text ) {
				self::sse_error( (string) ( $res['error'] ?? 'Stream error' ) );
			}

			self::stream_finish( $conv_id, $text, $citations, $confidence, $lat,
				$provider_name, (string) ( $res['model'] ?? '' ), $session_id, $settings );

		} else {
			// Fallback: non-streaming path (Gemini or no cURL)
			$chat = new Guru_CB_Chat_Service();
			$res  = $chat->answer( $msg, $lang, $settings, $history );
			if ( ! $res['ok'] ) {
				self::sse_error( (string) ( $res['error'] ?? 'Chat failed' ) );
			}
			$text = (string) ( $res['data']['text'] ?? '' );
			$lat  = (int) ( $res['data']['latency_ms'] ?? 0 );

			// Simulate streaming for the fallback path
			foreach ( str_split( $text, 12 ) as $chunk ) {
				echo "event: token\n";
				echo 'data: ' . wp_json_encode( array( 't' => $chunk ) ) . "\n\n";
				@flush();
			}
			self::stream_finish( $conv_id, $text, $citations, $confidence, $lat,
				(string) ( $res['data']['provider'] ?? '' ), (string) ( $res['data']['model'] ?? '' ),
				$session_id, $settings );
		}
	}

	/** Send a pre-built response as tokens + meta, then exit */
	private static function sse_send_full(
		string $text, array $citations, float $confidence,
		string $session_id, int $conv_id, array $settings
	): never {
		foreach ( str_split( $text, 12 ) as $chunk ) {
			echo "event: token\n";
			echo 'data: ' . wp_json_encode( array( 't' => $chunk ) ) . "\n\n";
			@flush();
		}
		self::stream_finish( $conv_id, $text, $citations, $confidence, 0, 'none', '', $session_id, $settings );
	}

	/** Emit meta + done events, log, exit */
	private static function stream_finish(
		int $conv_id, string $text, array $citations, float $confidence,
		int $lat, string $provider, string $model, string $session_id, array $settings
	): never {
		$meta = array(
			'citations'  => $citations,
			'confidence' => $confidence,
			'latency_ms' => $lat,
			'provider'   => $provider,
			'model'      => $model,
			'session_id' => $session_id,
		);

		echo "event: meta\n";
		echo 'data: ' . wp_json_encode( $meta ) . "\n\n";
		@flush();
		echo "event: done\ndata: {}\n\n";
		@flush();

		self::insert_message( $conv_id, 'assistant', $text,
			wp_json_encode( $citations ), $lat, $provider, $model );
		Guru_CB_Analytics_Service::event( 'chat', array(
			'provider'   => $provider,
			'model'      => $model,
			'latency_ms' => $lat,
			'confidence' => $confidence,
		) );
		exit;
	}

	/** Emit SSE error event and exit */
	private static function sse_error( string $msg ): never {
		echo "event: error\n";
		echo 'data: ' . wp_json_encode( array( 'error' => $msg ) ) . "\n\n";
		@flush();
		exit;
	}

	private static function get_history(int $conversation_id, int $limit = 6): array {
		global $wpdb;
		$msg_table = Guru_CB_DB::table('messages');
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$results = $wpdb->get_results($wpdb->prepare(
			"SELECT role, content FROM {$msg_table} WHERE conversation_id = %d ORDER BY id DESC LIMIT %d",
			$conversation_id,
			$limit
		), ARRAY_A);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
		if (empty($results)) {
			return array();
		}
		return array_reverse($results);
	}



	private static function upsert_conversation(string $session_id, string $lang, array $settings): int {
		global $wpdb;

		$conv_table = Guru_CB_DB::table('conversations');

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$conv_id = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$conv_table} WHERE session_id = %s", $session_id));
		if ($conv_id > 0) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update($conv_table, array('updated_at' => gmdate('Y-m-d H:i:s')), array('id' => $conv_id));
			return $conv_id;
		}

		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash
		$raw_ip     = isset( $_SERVER['REMOTE_ADDR'] ) ? wp_unslash( $_SERVER['REMOTE_ADDR'] ) : '0.0.0.0';
		$ip         = filter_var( $raw_ip, FILTER_VALIDATE_IP ) ? $raw_ip : '0.0.0.0';
		$ip_hash    = hash('sha256', $ip . '|' . wp_salt('nonce'));
		$raw_ua     = isset( $_SERVER['HTTP_USER_AGENT'] ) ? wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) : '';
		$user_agent = sanitize_text_field( $raw_ua );
		// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->insert($conv_table, array(
			'session_id'   => $session_id,
			'user_ip_hash' => !empty($settings['anonymous_mode']) ? null : $ip_hash,
			'user_agent'   => $user_agent,
			'lang'         => $lang,
			'created_at'   => gmdate('Y-m-d H:i:s'),
			'updated_at'   => gmdate('Y-m-d H:i:s'),
		));

		$conv_id = (int) $wpdb->insert_id;
		if ($conv_id <= 0) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			error_log('Guru ChatBot: failed to create conversation for session ' . $session_id . ' — ' . $wpdb->last_error);
		}

		return $conv_id;
	}

	private static function insert_message(int $conversation_id, string $role, string $content, ?string $citations_json, ?int $latency_ms, ?string $provider, ?string $model): void {
		global $wpdb;
		$msg_table = Guru_CB_DB::table('messages');

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->insert($msg_table, array(
			'conversation_id' => $conversation_id,
			'role' => $role,
			'content' => $content,
			'citations_json' => $citations_json,
			'latency_ms' => $latency_ms,
			'provider' => $provider,
			'model' => $model,
			'created_at' => gmdate('Y-m-d H:i:s'),
		));
	}
}
