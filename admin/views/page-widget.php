<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals
if (!current_user_can('manage_options')) {
	wp_die('Forbidden');
}

$settings = Guru_CB_Settings::get_all();
$icon_url = (string) ( $settings['widget_icon_url'] ?? '' );

?>
<div class="wrap guru-cb-wrap">
	<div class="guru-cb-top">
		<div>
			<h1>Chat Widget</h1>
			<div class="guru-cb-sub">Customize the frontend chat experience</div>
		</div>
	</div>

	<div class="guru-cb-panel">
		<div class="guru-cb-panel-title">Widget settings</div>
		<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="guru-cb-form">
			<input type="hidden" name="action" value="guru_cb_save_settings" />
			<input type="hidden" name="return_page" value="guru-chatbot-widget" />
			<?php wp_nonce_field('guru_cb_save_settings'); ?>

			<div class="guru-cb-checks">
				<input type="hidden" name="widget_enabled" value="0" />
				<label><input type="checkbox" name="widget_enabled" <?php checked(!empty($settings['widget_enabled'])); ?> /> Enable widget</label>
			</div>

			<div class="guru-cb-grid">
				<label class="guru-cb-field">
					<span>Chatbot name</span>
					<input type="text" name="widget_bot_name" value="<?php echo esc_attr((string) $settings['widget_bot_name']); ?>" />
				</label>
				<label class="guru-cb-field">
					<span>Position</span>
					<select name="widget_position">
						<option value="right" <?php selected($settings['widget_position'], 'right'); ?>>Right</option>
						<option value="left"  <?php selected($settings['widget_position'], 'left');  ?>>Left</option>
					</select>
				</label>
			</div>

			<div class="guru-cb-grid">
				<label class="guru-cb-field">
					<span>Primary color</span>
					<input type="text" name="widget_primary_color" class="guru-cb-color-picker" value="<?php echo esc_attr((string) $settings['widget_primary_color']); ?>" />
				</label>
				<label class="guru-cb-field">
					<span>Welcome message</span>
					<input type="text" name="widget_welcome_message" value="<?php echo esc_attr((string) $settings['widget_welcome_message']); ?>" />
				</label>
			</div>

			<div class="guru-cb-grid">
				<label class="guru-cb-field">
					<span>Learn more label</span>
					<input type="text" name="widget_citations_label" value="<?php echo esc_attr((string) $settings['widget_citations_label']); ?>" placeholder="Learn more:" />
					<span class="description">Text shown above the source links footer.</span>
				</label>
				<div class="guru-cb-field"></div>
			</div>

			<!-- Contact info — used in AI responses when users ask to reach out -->
			<div class="guru-cb-panel-title" style="margin-top:20px;">Contact &amp; reach out</div>
			<p class="description" style="margin-bottom:10px;">
				When a visitor asks to get in touch, request a proposal, or contact you, the chatbot will use these details.
				Leave blank if you don't want the bot to mention them.
			</p>
			<div class="guru-cb-grid">
				<label class="guru-cb-field">
					<span>Contact form URL</span>
					<input type="url" name="widget_contact_url"
						value="<?php echo esc_attr((string) ($settings['widget_contact_url'] ?? '')); ?>"
						placeholder="https://yoursite.com/contact" />
					<span class="description">Full URL of your contact / quote request page.</span>
				</label>
				<label class="guru-cb-field">
					<span>Phone / WhatsApp number</span>
					<input type="text" name="widget_contact_phone"
						value="<?php echo esc_attr((string) ($settings['widget_contact_phone'] ?? '')); ?>"
						placeholder="+1 (555) 000-0000" />
					<span class="description">Displayed as-is in the chatbot response.</span>
				</label>
			</div>

			<!-- ============================================================
			     Chatbot Icon — WordPress media library picker
			     ============================================================ -->
			<div class="guru-cb-panel-title" style="margin-top:20px;">Fallback links ("Learn more")</div>
			<p class="description" style="margin-bottom:10px;">
				These links will be displayed under "Learn more" when a visitor asks a general question (like "Hi" or "Hello") 
				or when no specific matching content is found in your knowledge base.<br>
				Enter one per line as: <strong>Title | URL</strong> (e.g. <code>Services | https://yoursite.com/services</code>)
			</p>
			<div class="guru-cb-field" style="width:100%;">
				<textarea name="widget_fallback_links" rows="4" style="width:100%;font-family:monospace;"><?php echo esc_textarea((string) ($settings['widget_fallback_links'] ?? '')); ?></textarea>
			</div>

			<div class="guru-cb-panel-title" style="margin-top:20px;">Chatbot icon</div>

			<div class="guru-cb-icon-picker">
				<div class="guru-cb-icon-preview" id="guru-cb-icon-preview">
					<?php if ('' !== $icon_url) : ?>
						<img src="<?php echo esc_url($icon_url); ?>" alt="Current icon" />
					<?php else : ?>
						<span class="guru-cb-icon-placeholder">No icon set</span>
					<?php endif; ?>
				</div>

				<div class="guru-cb-icon-actions">
					<p class="description" style="margin-bottom:8px;">
						Used as the bot avatar in the chat header.<br>
						Recommended: square image, at least <strong>64×64px</strong> (PNG or SVG with transparency works best).
					</p>
					<button type="button" class="button" id="guru-cb-icon-choose">Choose image</button>
					<button type="button" class="button" id="guru-cb-icon-clear" style="margin-left:6px;<?php echo '' === $icon_url ? 'display:none;' : ''; ?>">Remove</button>
				</div>

				<!-- Hidden field carries the URL to the server -->
				<input type="hidden" name="widget_icon_url" id="guru-cb-icon-url" value="<?php echo esc_attr($icon_url); ?>" />
			</div>

			<div class="guru-cb-actions">
				<button class="button button-primary" type="submit">Save settings</button>
			</div>
		</form>
	</div>
</div>

