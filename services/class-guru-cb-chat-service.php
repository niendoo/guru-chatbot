<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
class Guru_CB_Chat_Service {

	public function answer( string $message, string $lang, array $settings, array $history = array() ): array {
		$retrieval = new Guru_CB_Retrieval_Service();
		$r         = $retrieval->retrieve( $message, $lang, $settings, $history );

		if ( ! $r['ok'] ) {
			// Retrieval itself failed (embedding API down, etc.) — surface the real error.
			return array( 'ok' => false, 'error' => (string) $r['error'], 'data' => null );
		}

		$chunks    = (array) ( $r['chunks'] ?? array() );
		$citations = array();
		foreach ( $chunks as $i => $c ) {
			$citations[] = array(
				'index' => $i + 1,
				'title' => (string) ( $c['title'] ?? '' ),
				'url'   => (string) ( $c['url']   ?? '' ),
				'sim'   => (float)  ( $c['sim']   ?? 0 ),
			);
		}

		$confidence = isset( $chunks[0]['sim'] )
			? max( 0.0, min( 1.0, (float) $chunks[0]['sim'] ) )
			: 0.0;

		// -----------------------------------------------------------------
		// CASE 1: No chunks at all — this often happens with greetings
		// like "Hi" or "Hello". We proceed to the LLM to allow for 
		// natural conversation, passing an empty context.
		// -----------------------------------------------------------------
		if ( empty( $chunks ) ) {
			$low_context = true;
		}

		// -----------------------------------------------------------------
		// CASE 2: We have chunks — ALWAYS call the LLM regardless of the
		// confidence score. The LLM is better at judging relevance than a
		// hard numeric cutoff. Pass the confidence level so the prompt can
		// instruct it to hedge when context is weak.
		// -----------------------------------------------------------------
		$threshold   = (float) ( $settings['confidence_threshold'] ?? 0.25 );
		$low_context = empty( $chunks ) || ( $confidence < $threshold );

		// If confidence is low (common with greetings), use curated fallback links if provided.
		if ( $low_context ) {
			$fallbacks = $this->get_fallback_citations( $settings );
			if ( ! empty( $fallbacks ) ) {
				$citations = $fallbacks;
			}
		}

		$prompt   = new Guru_CB_Prompt_Service();
		$messages = $prompt->build_messages( $message, $settings, $chunks, $lang, $low_context, $history );

		$provider_name = (string) ( $settings['provider'] ?? 'openai' );
		$provider      = 'gemini' === $provider_name
			? new Guru_CB_Gemini_Provider()
			: new Guru_CB_OpenAI_Provider();

		$start = microtime( true );
		$res   = $provider->chat( $messages, $settings, $chunks );
		$lat   = (int) round( ( microtime( true ) - $start ) * 1000 );

		if ( ! $res['ok'] ) {
			return array( 'ok' => false, 'error' => (string) $res['error'], 'data' => null );
		}

		return array(
			'ok'    => true,
			'error' => null,
			'data'  => array(
				'text'       => (string) ( $res['data']['text'] ?? '' ),
				'citations'  => $citations,
				'confidence' => $confidence,
				'latency_ms' => $lat,
				'provider'   => $provider->name(),
				'model'      => (string) ( $res['model'] ?? '' ),
			),
		);
	}

	/**
	 * Parse the 'Title | URL' fallback links from settings.
	 */
	public function get_fallback_citations( array $settings ): array {
		$raw = (string) ( $settings['widget_fallback_links'] ?? '' );
		if ( empty( $raw ) ) {
			return array();
		}

		$lines     = explode( "\n", str_replace( "\r", "", $raw ) );
		$citations = array();
		$idx       = 1;

		foreach ( $lines as $line ) {
			$line = trim( $line );
			if ( '' === $line ) continue;

			$parts = explode( '|', $line );
			$title = trim( $parts[0] ?? '' );
			$url   = trim( $parts[1] ?? '' );

			if ( '' === $title && '' === $url ) continue;

			$citations[] = array(
				'index' => $idx++,
				'title' => $title ?: $url,
				'url'   => $url,
				'sim'   => 0.0,
			);
		}

		return array_slice( $citations, 0, 10 );
	}

	// -------------------------------------------------------------------------
	// Called when the vector store has zero chunks — indexing has not run yet
	// or produced no content.
	// -------------------------------------------------------------------------
	private function no_index_response( array $settings ): array {
		$bot_name = (string) ( $settings['widget_bot_name'] ?? 'Guru' );
		$text     = "Hi! I'm {$bot_name}. My knowledge base is still being set up — "
			. "content indexing may still be in progress.\n\n"
			. "Please try again in a few minutes once indexing completes. "
			. "If this message persists, ask your site administrator to check the indexing status.";

		return array(
			'ok'    => true,
			'error' => null,
			'data'  => array(
				'text'       => $text,
				'citations'  => array(),
				'confidence' => 0.0,
				'latency_ms' => 0,
				'provider'   => 'none',
				'model'      => '',
			),
		);
	}
}
