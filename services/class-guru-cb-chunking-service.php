<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
class Guru_CB_Chunking_Service {

	/**
	 * Hard limit per OpenAI's embedding API (8192 tokens).
	 * We use a conservative char estimate: 1 token ≈ 4 chars.
	 * Max safe chars = 8000 * 4 = 32 000 (leaves 192 token headroom).
	 */
	private const MAX_TOKENS    = 8000;
	private const CHARS_PER_TOK = 4;

	public function chunk( string $text, array $meta, array $settings ): array {
		$target  = max( 100, (int) ( $settings['chunk_target_tokens']  ?? 550 ) );
		$overlap = max( 0,   (int) ( $settings['chunk_overlap_tokens'] ?? 90  ) );

		// ------------------------------------------------------------------
		// Step 1: split into sentences (or paragraphs when sentences fail).
		// This prevents a single Elementor-collapsed line from becoming one
		// giant 20 000-char chunk that exceeds the embedding token limit.
		// ------------------------------------------------------------------
		$sentences = $this->split_sentences( $text );
		if ( empty( $sentences ) ) {
			return array();
		}

		// ------------------------------------------------------------------
		// Step 2: pack sentences into chunks that respect $target tokens.
		// ------------------------------------------------------------------
		$chunks      = array();
		$buf         = array();  // sentence strings in current chunk
		$buf_tokens  = 0;
		$chunk_index = 0;

		$flush = function () use ( &$chunks, &$buf, &$buf_tokens, &$chunk_index, $meta, $overlap ) {
			if ( empty( $buf ) ) {
				return;
			}
			$text_out = trim( implode( ' ', $buf ) );
			if ( '' === $text_out ) {
				return;
			}
			// Hard-cap: truncate if still over limit (safety net).
			$text_out = $this->hard_truncate( $text_out );

			$chunks[] = array_merge( $meta, array(
				'chunk_text'  => $text_out,
				'chunk_index' => $chunk_index++,
				'token_count' => $this->approx_tokens( $text_out ),
			) );

			// Carry-over overlap: keep the last N tokens worth of sentences.
			if ( $overlap > 0 ) {
				$carry       = array();
				$carry_toks  = 0;
				foreach ( array_reverse( $buf ) as $s ) {
					$st = $this->approx_tokens( $s );
					if ( $carry_toks + $st > $overlap ) {
						break;
					}
					array_unshift( $carry, $s );
					$carry_toks += $st;
				}
				$buf        = $carry;
				$buf_tokens = $carry_toks;
			} else {
				$buf        = array();
				$buf_tokens = 0;
			}
		};

		foreach ( $sentences as $sent ) {
			$sent_tokens = $this->approx_tokens( $sent );

			// A single sentence is already over the target — hard-split it.
			if ( $sent_tokens >= $target ) {
				$flush();
				foreach ( $this->split_long_sentence( $sent, $target ) as $part ) {
					$text_out = $this->hard_truncate( $part );
					if ( '' !== $text_out ) {
						$chunks[] = array_merge( $meta, array(
							'chunk_text'  => $text_out,
							'chunk_index' => $chunk_index++,
							'token_count' => $this->approx_tokens( $text_out ),
						) );
					}
				}
				$buf        = array();
				$buf_tokens = 0;
				continue;
			}

			// Adding this sentence would overflow the chunk — flush first.
			if ( $buf_tokens + $sent_tokens >= $target ) {
				$flush();
			}

			$buf[]       = $sent;
			$buf_tokens += $sent_tokens;
		}

		$flush();

		return $chunks;
	}

	// -------------------------------------------------------------------------
	// Helpers
	// -------------------------------------------------------------------------

	/**
	 * Split text into sentences, falling back to line/paragraph splits.
	 * Handles English punctuation; good enough for all European languages too.
	 */
	private function split_sentences( string $text ): array {
		// Normalise whitespace but preserve sentence boundaries.
		$text = preg_replace( '/[ \t]+/', ' ', $text );
		$text = trim( (string) $text );

		// Split on sentence-ending punctuation followed by space + capital letter,
		// or on double-newlines (paragraph breaks).
		$parts = preg_split(
			'/(?<=[.!?])\s+(?=[A-ZÀ-Ÿ0-9"\'(])|(?:\n{2,})/',
			$text,
			-1,
			PREG_SPLIT_NO_EMPTY
		);

		if ( ! is_array( $parts ) || empty( $parts ) ) {
			return array( $text );
		}

		// Trim each part and discard empties.
		$out = array();
		foreach ( $parts as $p ) {
			$p = trim( (string) $p );
			if ( '' !== $p ) {
				$out[] = $p;
			}
		}

		return $out ?: array( $text );
	}

	/**
	 * When a single sentence is too large, word-split it into equal pieces.
	 *
	 * @return string[]
	 */
	private function split_long_sentence( string $sent, int $target ): array {
		$words  = preg_split( '/\s+/', $sent, -1, PREG_SPLIT_NO_EMPTY );
		if ( ! is_array( $words ) ) {
			return array( $this->hard_truncate( $sent ) );
		}

		$parts    = array();
		$buf      = array();
		$buf_toks = 0;

		foreach ( $words as $w ) {
			$wt = $this->approx_tokens( $w );
			if ( $buf_toks + $wt >= $target && ! empty( $buf ) ) {
				$parts[] = implode( ' ', $buf );
				$buf     = array();
				$buf_toks = 0;
			}
			$buf[]     = $w;
			$buf_toks += $wt;
		}
		if ( ! empty( $buf ) ) {
			$parts[] = implode( ' ', $buf );
		}

		return $parts;
	}

	/**
	 * Approximate token count: 1 token ≈ 4 UTF-8 chars (conservative).
	 */
	private function approx_tokens( string $text ): int {
		return max( 1, (int) ceil( mb_strlen( $text ) / self::CHARS_PER_TOK ) );
	}

	/**
	 * Hard-truncate a string to the maximum safe token length.
	 * This is a last-resort guard — chunking should prevent reaching here.
	 */
	private function hard_truncate( string $text ): string {
		$max_chars = self::MAX_TOKENS * self::CHARS_PER_TOK;
		if ( mb_strlen( $text ) <= $max_chars ) {
			return $text;
		}
		return mb_substr( $text, 0, $max_chars );
	}
}
