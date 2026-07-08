<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
class Guru_CB_HTTP {
	public static function post_json(string $url, array $headers, array $body, int $timeout = 25): array {
		$args = array(
			'headers' => array_merge(
				array('Content-Type' => 'application/json'),
				$headers
			),
			'body' => wp_json_encode($body),
			'timeout' => $timeout,
			'redirection' => 0,
		);

		$res = wp_remote_post($url, $args);
		if (is_wp_error($res)) {
			return array('ok' => false, 'status' => 0, 'error' => $res->get_error_message(), 'data' => null);
		}

		$status = (int) wp_remote_retrieve_response_code($res);
		$raw = (string) wp_remote_retrieve_body($res);
		$data = json_decode($raw, true);

		if ($status < 200 || $status >= 300) {
			return array('ok' => false, 'status' => $status, 'error' => $raw, 'data' => $data);
		}

		return array('ok' => true, 'status' => $status, 'error' => null, 'data' => $data);
	}

	public static function post_form(string $url, array $body, int $timeout = 25): array {
		$args = array(
			'headers' => array('Content-Type' => 'application/x-www-form-urlencoded'),
			'body' => $body,
			'timeout' => $timeout,
			'redirection' => 0,
		);

		$res = wp_remote_post($url, $args);
		if (is_wp_error($res)) {
			return array('ok' => false, 'status' => 0, 'error' => $res->get_error_message(), 'data' => null);
		}

		$status = (int) wp_remote_retrieve_response_code($res);
		$raw = (string) wp_remote_retrieve_body($res);
		$data = array();
		parse_str($raw, $data);

		if ($status < 200 || $status >= 300) {
			return array('ok' => false, 'status' => $status, 'error' => $raw, 'data' => $data);
		}

		return array('ok' => true, 'status' => $status, 'error' => null, 'data' => $data);
	}

	/**
	 * Streaming POST via WordPress HTTP API using http_api_curl.
	 * Calls $on_chunk(string $raw_bytes) as data arrives from the server.
	 * Returns array('ok'=>bool, 'error'=>string|null).
	 */
	public static function stream_post_json(
		string   $url,
		array    $headers,
		array    $body,
		callable $on_chunk,
		int      $timeout = 75
	): array {
		$apply_curl_opts = function ( $handle ) use ( $on_chunk ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions
			curl_setopt( $handle, CURLOPT_WRITEFUNCTION, function ( $ch, $data ) use ( $on_chunk ) {
				$on_chunk( $data );
				return strlen( $data );
			} );
		};

		add_action( 'http_api_curl', $apply_curl_opts, 10, 1 );

		$args = array(
			'method'      => 'POST',
			'headers'     => array_merge(
				array( 'Content-Type' => 'application/json' ),
				$headers
			),
			'body'        => wp_json_encode( $body ),
			'timeout'     => $timeout,
			'redirection' => 0,
		);

		$res = wp_remote_request( $url, $args );

		remove_action( 'http_api_curl', $apply_curl_opts, 10 );

		if ( is_wp_error( $res ) ) {
			return array( 'ok' => false, 'error' => $res->get_error_message() );
		}

		$status = (int) wp_remote_retrieve_response_code( $res );
		if ( $status < 200 || $status >= 300 ) {
			return array( 'ok' => false, 'error' => 'HTTP ' . $status );
		}

		return array( 'ok' => true, 'error' => null );
	}
}

