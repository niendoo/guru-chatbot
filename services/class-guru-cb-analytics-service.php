<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
class Guru_CB_Analytics_Service {
	public static function event(string $type, array $meta): void {
		global $wpdb;
		$table = Guru_CB_DB::table('events');
		$meta = self::sanitize_meta($meta);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->insert($table, array(
			'type' => $type,
			'meta_json' => wp_json_encode($meta),
			'created_at' => gmdate('Y-m-d H:i:s'),
		));
	}

	private static function sanitize_meta($value) {
		if (is_array($value)) {
			$out = array();
			foreach ($value as $k => $v) {
				$out[$k] = self::sanitize_meta($v);
			}
			return $out;
		}

		if (is_string($value)) {
			return self::redact_string($value);
		}

		return $value;
	}

	private static function redact_string(string $s): string {
		$s = preg_replace('/sk-[A-Za-z0-9]{16,}/', '[REDACTED]', $s);
		$s = preg_replace('/AIza[0-9A-Za-z\-_]{20,}/', '[REDACTED]', $s);
		$s = preg_replace('/\b6L[0-9A-Za-z\-_]{20,}\b/', '[REDACTED]', $s);
		return is_string($s) ? $s : '';
	}
}
