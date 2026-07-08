<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals
if (!current_user_can('manage_options')) {
	wp_die('Forbidden');
}

global $wpdb;

$settings = Guru_CB_Settings::get_all();
$chunks_table = Guru_CB_DB::table('chunks');
$events_table = Guru_CB_DB::table('events');

// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
$chunk_count = (int) $wpdb->get_var("SELECT COUNT(1) FROM {$chunks_table}");
$last_index = (string) $wpdb->get_var("SELECT MAX(updated_at) FROM {$chunks_table}");

$avg_latency = (float) $wpdb->get_var($wpdb->prepare("
	SELECT AVG(JSON_EXTRACT(meta_json, '$.latency_ms'))
	FROM {$events_table}
	WHERE type = %s
", 'chat'));
// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter

$has_openai = '' !== Guru_CB_Crypto::decrypt((string) ($settings['openai_api_key'] ?? ''));
$has_gemini = '' !== Guru_CB_Crypto::decrypt((string) ($settings['gemini_api_key'] ?? ''));

?>
<div class="wrap guru-cb-wrap">
	<div class="guru-cb-top">
		<div>
			<h1>Guru ChatBot</h1>
			<div class="guru-cb-sub">Self-hosted AI assistant trained on your site content</div>
		</div>
		<a class="button button-primary" href="<?php echo esc_url(admin_url('admin.php?page=guru-chatbot-indexing')); ?>">Index Content</a>
	</div>

	<?php
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if (!empty($_GET['updated'])) : ?>
		<div class="notice notice-success is-dismissible"><p>Settings saved.</p></div>
	<?php endif; ?>

	<div class="guru-cb-cards">
		<div class="guru-cb-card">
			<div class="k">Indexed chunks</div>
			<div class="v"><?php echo esc_html((string) $chunk_count); ?></div>
		</div>
		<div class="guru-cb-card">
			<div class="k">Last indexed</div>
			<div class="v"><?php echo esc_html($last_index ?: '—'); ?></div>
		</div>
		<div class="guru-cb-card">
			<div class="k">OpenAI key</div>
			<div class="v"><?php echo esc_html($has_openai ? 'Configured' : 'Missing'); ?></div>
		</div>
		<div class="guru-cb-card">
			<div class="k">Gemini key</div>
			<div class="v"><?php echo esc_html($has_gemini ? 'Configured' : 'Missing'); ?></div>
		</div>
		<div class="guru-cb-card">
			<div class="k">Avg latency</div>
			<div class="v"><?php echo esc_html($avg_latency ? (string) round($avg_latency) . ' ms' : '—'); ?></div>
		</div>
	</div>

	<div class="guru-cb-panel">
		<div class="guru-cb-panel-title">Quick actions</div>
		<div class="guru-cb-actions">
			<a class="button" href="<?php echo esc_url(admin_url('admin.php?page=guru-chatbot-ai')); ?>">AI Settings</a>
			<a class="button" href="<?php echo esc_url(admin_url('admin.php?page=guru-chatbot-widget')); ?>">Widget</a>
			<a class="button" href="<?php echo esc_url(admin_url('admin.php?page=guru-chatbot-security')); ?>">Security</a>
		</div>
	</div>
</div>

