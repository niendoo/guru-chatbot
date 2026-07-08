<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
class Guru_CB_Rate_Limit {
	public static function allow(string $key, int $limit, int $window_seconds): bool {
		$now = time();
		$bucket_key = 'guru_cb_rl_' . hash('sha256', $key . '|' . floor($now / $window_seconds));
		$val = (int) get_transient($bucket_key);
		if ($val >= $limit) {
			return false;
		}
		set_transient($bucket_key, $val + 1, $window_seconds + 5);
		return true;
	}
}

