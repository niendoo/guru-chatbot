<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
class Guru_CB_Gemini_Provider implements Guru_CB_Provider {
	public function name(): string {
		return 'gemini';
	}

	public function embed(array $texts, array $settings): array {
		$api_key = Guru_CB_Crypto::decrypt((string) ($settings['gemini_api_key'] ?? ''));
		if ('' === $api_key) {
			return array('ok' => false, 'error' => 'Gemini API key not configured', 'data' => null);
		}

		$model = (string) ($settings['embedding_model_gemini'] ?? '');
		if ('' === $model) {
			return array('ok' => false, 'error' => 'Gemini embedding model not configured', 'data' => null);
		}

		$texts = array_values(array_map('strval', $texts));
		if (empty($texts)) {
			return array('ok' => false, 'error' => 'No texts to embed', 'data' => null);
		}

		$requests = array();
		foreach ($texts as $t) {
			$requests[] = array(
				'model'   => 'models/' . $model,
				'content' => array(
					'parts' => array(
						array('text' => (string) $t),
					),
				),
			);
		}

		$res = Guru_CB_HTTP::post_json(
			'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode($model) . ':batchEmbedContents?key=' . rawurlencode($api_key),
			array(),
			array('requests' => $requests),
			75
		);

		if (!$res['ok']) {
			return array('ok' => false, 'error' => (string) $res['error'], 'data' => null);
		}

		$out = array();
		$embeddings = (array) ($res['data']['embeddings'] ?? array());
		foreach ($embeddings as $e) {
			$out[] = (array) ($e['values'] ?? array());
		}

		return array('ok' => true, 'error' => null, 'data' => $out, 'model' => $model);
	}

	public function chat(array $messages, array $settings, array $context_chunks): array {
		$api_key = Guru_CB_Crypto::decrypt((string) ($settings['gemini_api_key'] ?? ''));
		if ('' === $api_key) {
			return array('ok' => false, 'error' => 'Gemini API key not configured', 'data' => null);
		}

		$model = (string) ($settings['chat_model_gemini'] ?? 'gemini-2.5-flash');

		$parts = array();
		foreach ($messages as $m) {
			$role = (string) ($m['role'] ?? '');
			$content = (string) ($m['content'] ?? '');
			if ('' === $content) {
				continue;
			}
			$parts[] = array('text' => ($role ? ($role . ': ') : '') . $content);
		}

		$payload = array(
			'contents' => array(
				array(
					'role' => 'user',
					'parts' => $parts,
				),
			),
			'generationConfig' => array(
				'temperature' => (float) ($settings['temperature'] ?? 0.2),
				'maxOutputTokens' => (int) ($settings['max_tokens'] ?? 600),
			),
		);

		$res = Guru_CB_HTTP::post_json(
			'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode($model) . ':generateContent?key=' . rawurlencode($api_key),
			array(),
			$payload,
			75
		);

		if (!$res['ok']) {
			return array('ok' => false, 'error' => (string) $res['error'], 'data' => null);
		}

		$candidates = (array) ($res['data']['candidates'] ?? array());
		$text = '';
		if (!empty($candidates[0]['content']['parts'][0]['text'])) {
			$text = (string) $candidates[0]['content']['parts'][0]['text'];
		}

		return array('ok' => true, 'error' => null, 'data' => array('text' => $text), 'model' => $model);
	}
}

