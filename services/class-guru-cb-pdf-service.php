<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
class Guru_CB_PDF_Service {
	public function extract_pdf_text(string $file_path): string {
		if (!is_readable($file_path)) {
			return '';
		}

		if (!function_exists('shell_exec')) {
			return '';
		}

		$bin = $this->find_pdftotext();
		if ('' === $bin) {
			return '';
		}

		$tmp = wp_tempnam('guru-cb-pdf');
		if (!$tmp) {
			return '';
		}

		$cmd = escapeshellarg($bin) . ' -layout ' . escapeshellarg($file_path) . ' ' . escapeshellarg($tmp);
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_shell_exec
		shell_exec($cmd);

		if (!is_readable($tmp)) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			error_log('Guru ChatBot: pdftotext failed to produce output for ' . basename($file_path));
			wp_delete_file($tmp);
			return '';
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$text = file_get_contents($tmp);
		wp_delete_file($tmp);

		$text = is_string($text) ? $text : '';
		$text = wp_strip_all_tags($text, true);
		$text = preg_replace('/\s+/', ' ', $text);
		return trim((string) $text);
	}

	private function find_pdftotext(): string {
		$bin = '';
		if (stripos(PHP_OS, 'WIN') === 0) {
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_shell_exec
			$bin = (string) shell_exec('where pdftotext');
		} else {
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_shell_exec
			$bin = (string) shell_exec('command -v pdftotext');
		}

		$bin = trim(strtok($bin, "\r\n"));
		return is_string($bin) ? $bin : '';
	}
}

