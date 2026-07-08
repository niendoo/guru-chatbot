<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
interface Guru_CB_Provider {
	public function name(): string;
	public function embed(array $texts, array $settings): array;
	public function chat(array $messages, array $settings, array $context_chunks): array;
}

