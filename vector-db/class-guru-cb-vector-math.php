<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
class Guru_CB_Vector_Math {
	public static function pack_f32(array $floats): string {
		$out = '';
		foreach ($floats as $f) {
			$out .= pack('f', (float) $f);
		}
		return $out;
	}

	public static function unpack_f32(string $blob, int $dims): array {
		$out = array();
		$len = strlen($blob);
		$max = min($dims, (int) floor($len / 4));
		for ($i = 0; $i < $max; $i++) {
			$chunk = substr($blob, $i * 4, 4);
			$val = unpack('f', $chunk);
			$out[] = (float) $val[1];
		}
		return $out;
	}

	public static function dot(array $a, array $b): float {
		$sum = 0.0;
		$n = min(count($a), count($b));
		for ($i = 0; $i < $n; $i++) {
			$sum += ((float) $a[$i]) * ((float) $b[$i]);
		}
		return $sum;
	}

	public static function norm(array $a): float {
		return sqrt(self::dot($a, $a));
	}

	public static function normalize(array $a): array {
		$n = self::norm($a);
		if ($n <= 0.0) {
			return $a;
		}
		return array_map(fn($x) => ((float) $x) / $n, $a);
	}
}

