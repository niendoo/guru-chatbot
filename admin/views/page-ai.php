<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals
if (!current_user_can('manage_options')) {
	wp_die('Forbidden');
}

$settings = Guru_CB_Settings::get_all();
$openai_plain = Guru_CB_Crypto::decrypt((string) ($settings['openai_api_key'] ?? ''));
$gemini_plain = Guru_CB_Crypto::decrypt((string) ($settings['gemini_api_key'] ?? ''));
$openai_hint = '' !== $openai_plain ? ('Configured (ends with ' . substr($openai_plain, -4) . ')') : 'Not set';
$gemini_hint = '' !== $gemini_plain ? ('Configured (ends with ' . substr($gemini_plain, -4) . ')') : 'Not set';

?>
<div class="wrap guru-cb-wrap">
	<div class="guru-cb-top">
		<div>
			<h1>AI Settings</h1>
			<div class="guru-cb-sub">Choose provider, models, and generation behavior</div>
		</div>
	</div>

	<?php if ($settings['embedding_provider'] !== $settings['provider']) : ?>
		<div style="background:#fffbeb;border:1px solid #fcd34d;color:#92400e;padding:12px 16px;border-radius:8px;margin-bottom:20px;font-size:13px;">
			<strong>⚠ Important:</strong> Your Chat Provider (<?php echo esc_html(ucfirst($settings['provider'])); ?>) is different from your Embedding Provider (<?php echo esc_html(ucfirst($settings['embedding_provider'])); ?>). 
			To ensure the best search accuracy, it is highly recommended to use the same provider for both.
		</div>
	<?php endif; ?>

	<div style="background:#f0f9ff;border:1px solid #7dd3fc;color:#0369a1;padding:12px 16px;border-radius:8px;margin-bottom:20px;font-size:13px;">
		<strong>💡 Pro Tip:</strong> If you switch your **Embedding Model** or **AI Provider**, you <u>must</u> go to the <a href="<?php echo esc_url(admin_url('admin.php?page=guru-chatbot-indexing')); ?>">Content Indexing</a> page and run a <strong>Wipe & Re-index</strong>. Vector data is not compatible between different models.
	</div>

	<div class="guru-cb-panel">
		<div class="guru-cb-panel-title">Provider</div>
		<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="guru-cb-form">
			<input type="hidden" name="action" value="guru_cb_save_settings" />
			<input type="hidden" name="return_page" value="guru-chatbot-ai" />
			<?php wp_nonce_field('guru_cb_save_settings'); ?>

			<div class="guru-cb-grid">
				<label class="guru-cb-field">
					<span>AI provider</span>
					<select name="provider">
						<option value="openai" <?php selected($settings['provider'], 'openai'); ?>>OpenAI</option>
						<option value="gemini" <?php selected($settings['provider'], 'gemini'); ?>>Gemini</option>
					</select>
				</label>
			</div>

			<div class="guru-cb-provider guru-cb-provider-openai">
				<div class="guru-cb-grid">
					<label class="guru-cb-field">
						<span>OpenAI API key</span>
						<input type="password" name="openai_api_key" value="" autocomplete="new-password" placeholder="<?php echo esc_attr($openai_hint); ?>" />
						<span class="description">Keys are stored encrypted. This field is intentionally blank after saving; enter a new key to replace it.</span>
					</label>
				</div>
				<div class="guru-cb-checks">
					<input type="hidden" name="clear_openai_api_key" value="0" />
					<label><input type="checkbox" name="clear_openai_api_key" value="1" /> Clear OpenAI key</label>
				</div>

				<div class="guru-cb-grid">
					<label class="guru-cb-field">
						<span>Chat model</span>
						<select name="chat_model_openai">
							<option value="gpt-4.1" <?php selected($settings['chat_model_openai'], 'gpt-4.1'); ?>>gpt-4.1</option>
							<option value="gpt-4o" <?php selected($settings['chat_model_openai'], 'gpt-4o'); ?>>gpt-4o</option>
							<option value="gpt-4o-mini" <?php selected($settings['chat_model_openai'], 'gpt-4o-mini'); ?>>gpt-4o-mini</option>
						</select>
					</label>
					<label class="guru-cb-field">
						<span>Embedding model</span>
						<select name="embedding_model_openai">
							<option value="text-embedding-3-small" <?php selected($settings['embedding_model_openai'], 'text-embedding-3-small'); ?>>text-embedding-3-small</option>
							<option value="text-embedding-3-large" <?php selected($settings['embedding_model_openai'], 'text-embedding-3-large'); ?>>text-embedding-3-large</option>
						</select>
					</label>
				</div>
			</div>

			<div class="guru-cb-provider guru-cb-provider-gemini">
				<div class="guru-cb-grid">
					<label class="guru-cb-field">
						<span>Gemini API key</span>
						<input type="password" name="gemini_api_key" value="" autocomplete="new-password" placeholder="<?php echo esc_attr($gemini_hint); ?>" />
						<span class="description">Keys are stored encrypted. This field is intentionally blank after saving; enter a new key to replace it.</span>
					</label>
				</div>
				<div class="guru-cb-checks">
					<input type="hidden" name="clear_gemini_api_key" value="0" />
					<label><input type="checkbox" name="clear_gemini_api_key" value="1" /> Clear Gemini key</label>
				</div>

				<div class="guru-cb-grid">
					<label class="guru-cb-field">
						<span>Chat model</span>
						<select name="chat_model_gemini">
							<option value="gemini-2.5-pro" <?php selected($settings['chat_model_gemini'], 'gemini-2.5-pro'); ?>>gemini-2.5-pro</option>
							<option value="gemini-2.5-flash" <?php selected($settings['chat_model_gemini'], 'gemini-2.5-flash'); ?>>gemini-2.5-flash</option>
						</select>
					</label>
					<label class="guru-cb-field">
						<span>Embedding model</span>
						<select name="embedding_model_gemini">
							<option value="gemini-embedding-2" <?php selected($settings['embedding_model_gemini'], 'gemini-embedding-2'); ?>>gemini-embedding-2 (Latest / Multimodal)</option>
							<option value="gemini-embedding-001" <?php selected($settings['embedding_model_gemini'], 'gemini-embedding-001'); ?>>gemini-embedding-001 (Stable / Text-only)</option>
						</select>
					</label>
				</div>
			</div>

			<div class="guru-cb-grid">
				<label class="guru-cb-field">
					<span>Temperature</span>
					<input type="number" step="0.01" min="0" max="2" name="temperature" value="<?php echo esc_attr((string) $settings['temperature']); ?>" />
				</label>
				<label class="guru-cb-field">
					<span>Max tokens</span>
					<input type="number" min="1" name="max_tokens" value="<?php echo esc_attr((string) $settings['max_tokens']); ?>" />
				</label>
			</div>

			<div class="guru-cb-grid">
				<label class="guru-cb-field">
					<span>Candidate pool</span>
					<input type="number" min="10" name="candidate_pool" value="<?php echo esc_attr((string) $settings['candidate_pool']); ?>" />
				</label>
				<label class="guru-cb-field">
					<span>Context top K</span>
					<input type="number" min="1" name="context_top_k" value="<?php echo esc_attr((string) $settings['context_top_k']); ?>" />
				</label>
			</div>

			<div class="guru-cb-grid">
				<label class="guru-cb-field">
					<span>Confidence threshold</span>
					<input type="number" step="0.01" min="0" max="1" name="confidence_threshold" value="<?php echo esc_attr((string) $settings['confidence_threshold']); ?>" />
				</label>
			</div>

			<div class="guru-cb-actions">
				<button class="button button-primary" type="submit">Save settings</button>
			</div>
		</form>
	</div>
</div>
