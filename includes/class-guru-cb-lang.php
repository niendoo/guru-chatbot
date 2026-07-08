<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
class Guru_CB_Lang {
	public static function normalize(string $lang): string {
		$lang = trim($lang);
		if ('' === $lang) {
			return '';
		}

		$lang = str_replace('_', '-', $lang);
		$lang = strtolower($lang);

		$parts = explode('-', $lang);
		$base = (string) ($parts[0] ?? '');
		return '' !== $base ? $base : $lang;
	}
}

