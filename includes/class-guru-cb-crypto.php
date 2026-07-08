<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
class Guru_CB_Crypto {
	private const CIPHER = 'aes-256-gcm';

	public static function encrypt(string $plaintext): string {
		$plaintext = (string) $plaintext;
		if ('' === $plaintext) {
			return '';
		}

		if (!function_exists('openssl_encrypt')) {
			return '';
		}

		$key = self::key();
		$iv = random_bytes(12);
		$tag = '';

		$ciphertext = openssl_encrypt($plaintext, self::CIPHER, $key, OPENSSL_RAW_DATA, $iv, $tag);
		if (false === $ciphertext) {
			return '';
		}

		return base64_encode($iv . $tag . $ciphertext);
	}

	public static function decrypt(string $encoded): string {
		$encoded = (string) $encoded;
		if ('' === $encoded) {
			return '';
		}

		$raw = base64_decode($encoded, true);
		if (false === $raw) {
			return $encoded;
		}

		if (strlen($raw) < 12 + 16 + 1) {
			return $encoded;
		}

		if (!function_exists('openssl_decrypt')) {
			return '';
		}

		$iv = substr($raw, 0, 12);
		$tag = substr($raw, 12, 16);
		$ciphertext = substr($raw, 28);

		$key = self::key();
		$plaintext = openssl_decrypt($ciphertext, self::CIPHER, $key, OPENSSL_RAW_DATA, $iv, $tag);
		return false === $plaintext ? '' : (string) $plaintext;
	}

	private static function key(): string {
		return hash('sha256', wp_salt('auth') . wp_salt('secure_auth'), true);
	}
}

