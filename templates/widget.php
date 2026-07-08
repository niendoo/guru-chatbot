<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$guru_cb_settings = Guru_CB_Settings::get_all();
$guru_cb_pos      = (string) ( $guru_cb_settings['widget_position']    ?? 'right' );
$guru_cb_bot      = (string) ( $guru_cb_settings['widget_bot_name']    ?? 'Guru'  );
$guru_cb_icon_url = esc_url( (string) ( $guru_cb_settings['widget_icon_url'] ?? '' ) );
$guru_cb_initial  = mb_strtoupper( mb_substr( $guru_cb_bot, 0, 1 ) );

?>
<div id="guru-cb-root" data-position="<?php echo esc_attr( $guru_cb_pos ); ?>" style="--guru-cb-primary: <?php echo esc_attr( $guru_cb_settings['widget_primary_color'] ); ?>;">

	<button id="guru-cb-launcher" type="button" aria-haspopup="dialog" aria-controls="guru-cb-panel">
		<div class="guru-cb-launcher-icon-wrapper">
			<svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
				<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path>
			</svg>
		</div>
		<svg class="guru-cb-launcher-close" width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
			<line x1="18" y1="6" x2="6" y2="18"></line>
			<line x1="6" y1="6" x2="18" y2="18"></line>
		</svg>
	</button>

	<div id="guru-cb-panel" role="dialog" aria-modal="false" aria-label="<?php echo esc_attr( $guru_cb_bot ); ?>">

		<div id="guru-cb-header">
			<div class="guru-cb-header-left">
				<div class="guru-cb-avatar" aria-hidden="true">
					<?php if ( '' !== $guru_cb_icon_url ) : ?>
						<img src="<?php echo esc_url( $guru_cb_icon_url ); ?>" alt="" />
					<?php else : ?>
						<?php echo esc_html( $guru_cb_initial ); ?>
					<?php endif; ?>
				</div>
				<div class="guru-cb-header-info">
					<span id="guru-cb-title"><?php echo esc_html( $guru_cb_bot ); ?></span>
					<div class="guru-cb-status">
						<span class="guru-cb-status-dot" aria-hidden="true"></span>
						<span>Online</span>
					</div>
				</div>
			</div>
			<button id="guru-cb-close" type="button" aria-label="Close chat">
				<svg width="14" height="14" viewBox="0 0 14 14" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
					<path d="M1 1l12 12M13 1L1 13" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>
				</svg>
			</button>
		</div>

		<div id="guru-cb-messages" role="log" aria-live="polite" aria-label="Chat messages"></div>

		<div id="guru-cb-form-container">
			<div id="guru-cb-turnstile"></div>
			<input
				id="guru-cb-input"
				type="text"
				autocomplete="off"
				placeholder="Ask me anything&#x2026;"
				aria-label="Your message"
			/>
			<button id="guru-cb-send" type="button" aria-label="Send message">
				<svg width="16" height="16" viewBox="0 0 16 16" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
					<path d="M14 8L2 2l2.5 6L2 14l12-6z" fill="currentColor"/>
				</svg>
			</button>
		</div>

	</div>
</div>

