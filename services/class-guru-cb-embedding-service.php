<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
class Guru_CB_Embedding_Service {
	public function embed_query(string $query, array $settings): array {
		$provider = (string) ($settings['embedding_provider'] ?? $settings['provider'] ?? 'openai');
		$p = $this->provider($provider);
		if (!$p) {
			return array('ok' => false, 'error' => 'Embedding provider not available', 'data' => null);
		}

		$res = $p->embed(array($query), $settings);
		if (!$res['ok']) {
			return array('ok' => false, 'error' => (string) $res['error'], 'data' => null);
		}

		$vec = (array) ($res['data'][0] ?? array());
		$vec = Guru_CB_Vector_Math::normalize($vec);

		return array(
			'ok'       => true,
			'error'    => null,
			'data'     => $vec,
			'provider' => $p->name(),
			'model'    => (string) ($res['model'] ?? ''),
		);
	}

	public function embed_texts(array $texts, array $settings): array {
		$provider = (string) ($settings['embedding_provider'] ?? $settings['provider'] ?? 'openai');
		$p = $this->provider($provider);
		if (!$p) {
			return array('ok' => false, 'error' => 'Embedding provider not available', 'data' => null);
		}

		$res = $p->embed($texts, $settings);
		if (!$res['ok']) {
			return $res;
		}
		$res['provider'] = $p->name();
		return $res;
	}

	private function provider(string $name): ?Guru_CB_Provider {
		if ('gemini' === $name) {
			return new Guru_CB_Gemini_Provider();
		}
		return new Guru_CB_OpenAI_Provider();
	}
}
