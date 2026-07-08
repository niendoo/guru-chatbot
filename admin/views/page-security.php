<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals
if (!current_user_can('manage_options')) {
	wp_die('Forbidden');
}

$settings = Guru_CB_Settings::get_all();

?>
<div class="wrap guru-cb-wrap">
	<div class="guru-cb-top">
		<div>
			<h1>Security &amp; Privacy</h1>
			<div class="guru-cb-sub">Protect your chatbot and control data retention</div>
		</div>
	</div>

	<div class="guru-cb-panel">
		<div class="guru-cb-panel-title">Rate limiting</div>
		<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="guru-cb-form">
			<input type="hidden" name="action" value="guru_cb_save_settings" />
			<input type="hidden" name="return_page" value="guru-chatbot-security" />
			<?php wp_nonce_field('guru_cb_save_settings'); ?>

			<div class="guru-cb-grid">
				<label class="guru-cb-field">
					<span>Requests per minute (per IP)</span>
					<input type="number" name="rate_limit_per_minute" min="1" value="<?php echo esc_attr((string) $settings['rate_limit_per_minute']); ?>" />
				</label>
				<label class="guru-cb-field">
					<span>Retention (days)</span>
					<input type="number" name="retention_days" min="1" value="<?php echo esc_attr((string) $settings['retention_days']); ?>" />
				</label>
			</div>

			<div class="guru-cb-checks">
				<input type="hidden" name="anonymous_mode" value="0" />
				<label><input type="checkbox" name="anonymous_mode" <?php checked(!empty($settings['anonymous_mode'])); ?> /> Anonymous mode (do not store IP hash)</label>
			</div>

			<div class="guru-cb-panel-title" style="margin-top:18px;">Cloudflare Turnstile (Anti-Spam)</div>
			<div class="guru-cb-checks">
				<input type="hidden" name="turnstile_enabled" value="0" />
				<label><input type="checkbox" name="turnstile_enabled" <?php checked(!empty($settings['turnstile_enabled'])); ?> /> Enable Turnstile for public chat</label>
			</div>
 
			<div class="guru-cb-grid">
				<label class="guru-cb-field">
					<span>Turnstile site key</span>
					<input type="text" name="turnstile_site_key" value="<?php echo esc_attr((string) $settings['turnstile_site_key']); ?>" />
				</label>
				<label class="guru-cb-field">
					<span>Turnstile secret</span>
					<input type="password" name="turnstile_secret" value="" autocomplete="new-password" placeholder="Leave blank to keep existing" />
				</label>
			</div>
			<div class="guru-cb-checks">
				<input type="hidden" name="clear_turnstile_secret" value="0" />
				<label><input type="checkbox" name="clear_turnstile_secret" value="1" /> Clear Turnstile secret</label>
			</div>

			<div class="guru-cb-panel-title" style="margin-top:18px;">Data retention</div>
			<div class="guru-cb-checks">
				<input type="hidden" name="preserve_data_on_uninstall" value="0" />
				<label><input type="checkbox" name="preserve_data_on_uninstall" <?php checked(!empty($settings['preserve_data_on_uninstall'])); ?> /> Preserve data on uninstall</label>
				<p class="description">If enabled, the chatbot's database tables and settings will <strong>not</strong> be deleted when you uninstall the plugin. Recommended if you plan to reinstall later.</p>
			</div>

			<div class="guru-cb-actions">
				<button class="button button-primary" type="submit">Save settings</button>
			</div>
		</form>
	</div>
</div>
