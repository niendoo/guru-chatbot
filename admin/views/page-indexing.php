<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals
if (!current_user_can('manage_options')) {
	wp_die('Forbidden');
}

$settings = Guru_CB_Settings::get_all();
$post_types = get_post_types(array('public' => true), 'objects');
$excluded = array('attachment', 'revision', 'nav_menu_item');

?>
<div class="wrap guru-cb-wrap">
	<div class="guru-cb-top">
		<div>
			<h1>Content Indexing</h1>
			<div class="guru-cb-sub">Crawl, chunk, embed, and index your website content</div>
		</div>
		<div class="guru-cb-top-actions">
			<button class="button button-primary" id="guru-cb-index-all" type="button">Index all content</button>
			<button class="button button-secondary" id="guru-cb-index-resume" type="button" style="display:none;">▶ Resume</button>
			<button class="button" id="guru-cb-index-stop" type="button" style="display:none;color:#b32d2e;border-color:#b32d2e;" aria-label="Stop indexing">⬛ Stop indexing</button>
		</div>
	</div>

	<div class="guru-cb-panel">
		<div class="guru-cb-panel-title">Index settings</div>
		<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="guru-cb-form">
			<input type="hidden" name="action" value="guru_cb_save_settings" />
			<input type="hidden" name="return_page" value="guru-chatbot-indexing" />
			<input type="hidden" name="index_include_post_types_present" value="1" />
			<?php wp_nonce_field('guru_cb_save_settings'); ?>

			<div class="guru-cb-panel-title">Post types</div>
			<div class="guru-cb-checks">
				<?php foreach ((array) $post_types as $pt) : ?>
					<?php
						if (!is_object($pt) || empty($pt->name) || in_array($pt->name, $excluded, true)) {
							continue;
						}
						$name = (string) $pt->name;
						$label = !empty($pt->labels->singular_name) ? (string) $pt->labels->singular_name : $name;
						$checked = in_array($name, (array) ($settings['index_include_post_types'] ?? array()), true);
					?>
					<label>
						<input type="checkbox" name="index_include_post_types[]" value="<?php echo esc_attr($name); ?>" <?php checked($checked); ?> />
						<?php echo esc_html($label); ?>
					</label>
				<?php endforeach; ?>
			</div>

			<div class="guru-cb-grid">
				<label class="guru-cb-field">
					<span>Chunk target (approx tokens)</span>
					<input type="number" name="chunk_target_tokens" value="<?php echo esc_attr((string) $settings['chunk_target_tokens']); ?>" min="120" />
				</label>
				<label class="guru-cb-field">
					<span>Chunk overlap (approx tokens)</span>
					<input type="number" name="chunk_overlap_tokens" value="<?php echo esc_attr((string) $settings['chunk_overlap_tokens']); ?>" min="0" />
				</label>
			</div>

			<div class="guru-cb-checks">
				<input type="hidden" name="index_include_menus" value="0" />
				<label><input type="checkbox" name="index_include_menus" <?php checked(!empty($settings['index_include_menus'])); ?> /> Include menus/navigation labels</label>
				<input type="hidden" name="index_include_products" value="0" />
				<label><input type="checkbox" name="index_include_products" <?php checked(!empty($settings['index_include_products'])); ?> /> Include WooCommerce products</label>
				<input type="hidden" name="index_include_acf" value="0" />
				<label><input type="checkbox" name="index_include_acf" <?php checked(!empty($settings['index_include_acf'])); ?> /> Include ACF/custom fields</label>
				<input type="hidden" name="index_include_seo_meta" value="0" />
				<label><input type="checkbox" name="index_include_seo_meta" <?php checked(!empty($settings['index_include_seo_meta'])); ?> /> Include SEO metadata</label>
				<input type="hidden" name="index_include_pdfs" value="0" />
				<label><input type="checkbox" name="index_include_pdfs" <?php checked(!empty($settings['index_include_pdfs'])); ?> /> Include PDFs (advanced)</label>
			</div>

			<div class="guru-cb-actions">
				<button class="button button-secondary" type="submit">Save settings</button>
				<a class="button" href="<?php echo esc_url(admin_url('admin.php?page=guru-chatbot')); ?>">Back to dashboard</a>
			</div>
		</form>
	</div>

	<div class="guru-cb-panel">
		<div class="guru-cb-panel-title">Index status</div>

		<div id="guru-cb-error-banner" style="display:none;background:#fef2f2;border:1px solid #fca5a5;color:#991b1b;padding:10px 14px;border-radius:6px;margin-bottom:12px;font-size:13px;"></div>

		<div class="guru-cb-progress">
			<div class="guru-cb-progress-bar"><div id="guru-cb-progress-bar"></div></div>
			<div id="guru-cb-progress" class="guru-cb-health">—</div>
		</div>
		<div id="guru-cb-health" class="guru-cb-health">Loading…</div>

		<div style="margin-top:10px;display:flex;gap:8px;flex-wrap:wrap;">
			<button class="button" id="guru-cb-diagnose-btn" type="button">🔍 Run Diagnostics</button>
			<button class="button" id="guru-cb-reindex-btn" type="button" style="color:#b32d2e;border-color:#b32d2e;">⚠ Wipe & Re-index All</button>
			<button class="button" id="guru-cb-reset-btn" type="button" style="color:#92400e;border-color:#92400e;">↺ Reset Index State</button>
		</div>

		<div id="guru-cb-diagnose-panel" style="display:none;margin-top:14px;">
			<div class="guru-cb-panel-title">Diagnostic Results</div>
			<table class="widefat striped" id="guru-cb-diagnose-table">
				<thead><tr><th>Check</th><th>Status</th><th>Detail</th></tr></thead>
				<tbody></tbody>
			</table>
		</div>
	<div class="guru-cb-panel" id="guru-cb-skips-panel" style="<?php 
		global $wpdb;
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$total_skips = (int) $wpdb->get_var("SELECT COUNT(*) FROM " . Guru_CB_DB::table('skips'));
		echo ($total_skips === 0) ? 'display:none;' : ''; 
	?>">
		<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;">
			<div class="guru-cb-panel-title" style="margin:0;">Indexing Skips / Errors</div>
			<div style="display:flex;gap:8px;">
				<button class="button" id="guru-cb-reindex-skips-btn" type="button" style="font-size:11px;">🔄 Re-index All Failures</button>
				<button class="button" id="guru-cb-clear-skips-btn" type="button" style="font-size:11px;">🗑 Clear Error Log</button>
			</div>
		</div>
		<div class="guru-cb-sub" style="margin-bottom:12px;">These items failed to index. Fix the content (e.g. add text to empty posts) and click re-index.</div>
		<table class="widefat striped" id="guru-cb-skips-table">
			<thead>
				<tr>
					<th>Type</th>
					<th>Item</th>
					<th>Reason / Error</th>
					<th>Date</th>
					<th>Actions</th>
				</tr>
			</thead>
			<tbody></tbody>
		</table>
		<div id="guru-cb-skips-pagination" style="margin-top:15px;display:flex;justify-content:center;gap:10px;"></div>
	</div>
</div>

