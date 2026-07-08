<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
class Guru_CB_OpenAI_Provider implements Guru_CB_Provider {
	public function name(): string {
		return 'openai';
	}

	public function embed(array $texts, array $settings): array {
		$api_key = Guru_CB_Crypto::decrypt((string) ($settings['openai_api_key'] ?? ''));
		if ('' === $api_key) {
			return array('ok' => false, 'error' => 'OpenAI API key not configured', 'data' => null);
		}

		$model = (string) ($settings['embedding_model_openai'] ?? 'text-embedding-3-large');
		$texts = array_values(array_map('strval', $texts));
		if (empty($texts)) {
			return array('ok' => false, 'error' => 'No texts to embed', 'data' => null);
		}

		// Safety: truncate any text that exceeds the model's 8192 token limit.
		// 1 token ≈ 4 chars; we cap at 8000 tokens (32 000 chars) with headroom.
		$max_chars = 32000;
		$texts = array_map(
			fn($t) => mb_strlen($t) > $max_chars ? mb_substr($t, 0, $max_chars) : $t,
			$texts
		);

		$res = Guru_CB_HTTP::post_json(
			'https://api.openai.com/v1/embeddings',
			array('Authorization' => 'Bearer ' . $api_key),
			array('model' => $model, 'input' => $texts),
			60
		);

		if (!$res['ok']) {
			return array('ok' => false, 'error' => (string) $res['error'], 'data' => null);
		}

		$out = array();
		foreach ((array) ($res['data']['data'] ?? array()) as $row) {
			$out[] = (array) ($row['embedding'] ?? array());
		}

		return array('ok' => true, 'error' => null, 'data' => $out, 'model' => $model);
	}

	public function chat(array $messages, array $settings, array $context_chunks): array {
		$api_key = Guru_CB_Crypto::decrypt((string) ($settings['openai_api_key'] ?? ''));
		if ('' === $api_key) {
			return array('ok' => false, 'error' => 'OpenAI API key not configured', 'data' => null);
		}

		$model = (string) ($settings['chat_model_openai'] ?? 'gpt-4o-mini');

		$payload = array(
			'model'       => $model,
			'temperature' => (float) ($settings['temperature'] ?? 0.2),
			'max_tokens'  => (int)   ($settings['max_tokens']  ?? 400),
			'messages'    => $messages,
		);

		$res = Guru_CB_HTTP::post_json(
			'https://api.openai.com/v1/chat/completions',
			array('Authorization' => 'Bearer ' . $api_key),
			$payload,
			75
		);

		if (!$res['ok']) {
			return array('ok' => false, 'error' => (string) $res['error'], 'data' => null);
		}

		$text = (string) ($res['data']['choices'][0]['message']['content'] ?? '');
		return array('ok' => true, 'error' => null, 'data' => array('text' => $text), 'model' => $model);
	}

	/**
	 * True streaming chat — emits tokens as they arrive from the API.
	 * Calls $emit_token(string $token) for each content token.
	 * Returns array('ok'=>bool, 'text'=>string, 'model'=>string, 'error'=>string|null).
	 */
	public function stream_chat(
		array    $messages,
		array    $settings,
		callable $emit_token
	): array {
		$api_key = Guru_CB_Crypto::decrypt((string) ($settings['openai_api_key'] ?? ''));
		if ('' === $api_key) {
			return array('ok' => false, 'error' => 'OpenAI API key not configured', 'text' => '', 'model' => '');
		}

		$model = (string) ($settings['chat_model_openai'] ?? 'gpt-4o-mini');

		$payload = array(
			'model'       => $model,
			'temperature' => (float) ($settings['temperature'] ?? 0.2),
			'max_tokens'  => (int)   ($settings['max_tokens']  ?? 400),
			'messages'    => $messages,
			'stream'      => true,
		);

		$full_text = '';
		$buf       = ''; // partial SSE line buffer

		$on_chunk = function (string $raw) use (&$buf, &$full_text, $emit_token): void {
			$buf .= $raw;
			// Process complete SSE lines.
			while (false !== ($nl = strpos($buf, "\n"))) {
				$line = substr($buf, 0, $nl);
				$buf  = substr($buf, $nl + 1);
				$line = rtrim($line, "\r");

				if (!str_starts_with($line, 'data: ')) continue;
				$data = substr($line, 6);
				if ('[DONE]' === $data) continue;

				$obj = json_decode($data, true);
				if (!is_array($obj)) continue;

				$token = (string) ($obj['choices'][0]['delta']['content'] ?? '');
				if ('' === $token) continue;

				$full_text .= $token;
				$emit_token($token);
			}
		};

		$res = Guru_CB_HTTP::stream_post_json(
			'https://api.openai.com/v1/chat/completions',
			array('Authorization' => 'Bearer ' . $api_key),
			$payload,
			$on_chunk,
			75
		);

		if (!$res['ok']) {
			return array('ok' => false, 'error' => (string) $res['error'], 'text' => $full_text, 'model' => $model);
		}
		return array('ok' => true, 'error' => null, 'text' => $full_text, 'model' => $model);
	}
}

