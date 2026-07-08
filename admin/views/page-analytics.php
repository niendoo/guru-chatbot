<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals
if ( ! current_user_can( 'manage_options' ) ) {
	wp_die( 'Forbidden' );
}

global $wpdb;
$guru_cb_events_tbl = Guru_CB_DB::table( 'events' );

// phpcs:ignore WordPress.Security.NonceVerification.Recommended
$guru_cb_current_page = max( 1, absint( wp_unslash( $_GET['paged'] ?? 1 ) ) );
$guru_cb_per_page     = 50;
$guru_cb_offset       = ( $guru_cb_current_page - 1 ) * $guru_cb_per_page;

// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
$guru_cb_total_rows = (int) $wpdb->get_var( "SELECT COUNT(1) FROM {$guru_cb_events_tbl}" );
$guru_cb_total_pages = (int) ceil( $guru_cb_total_rows / $guru_cb_per_page );

// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
$guru_cb_rows = $wpdb->get_results( $wpdb->prepare( "SELECT type, meta_json, created_at FROM {$guru_cb_events_tbl} ORDER BY id DESC LIMIT %d OFFSET %d", $guru_cb_per_page, $guru_cb_offset ), ARRAY_A );

// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
$guru_cb_counts = $wpdb->get_results( "SELECT type, COUNT(1) c FROM {$guru_cb_events_tbl} GROUP BY type", ARRAY_A );

$guru_cb_count_map = array();
foreach ( (array) $guru_cb_counts as $guru_cb_c ) {
	$guru_cb_count_map[ (string) $guru_cb_c['type'] ] = (int) $guru_cb_c['c'];
}

?>
<div class="wrap guru-cb-wrap">
	<div class="guru-cb-top">
		<div>
			<h1>Analytics</h1>
			<div class="guru-cb-sub">Basic usage and error tracking</div>
		</div>
		<div class="guru-cb-actions" style="margin-top: 15px;">
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('Clear all analytics logs?');">
				<input type="hidden" name="action" value="guru_cb_clear_analytics" />
				<?php wp_nonce_field( 'guru_cb_clear_analytics' ); ?>
				<button type="submit" class="button button-link-delete">Empty Log</button>
			</form>
		</div>
	</div>

	<div class="guru-cb-cards">
		<div class="guru-cb-card">
			<div class="k">Chats</div>
			<div class="v"><?php echo esc_html( (string) ( $guru_cb_count_map['chat'] ?? 0 ) ); ?></div>
		</div>
		<div class="guru-cb-card">
			<div class="k">Errors</div>
			<div class="v"><?php echo esc_html( (string) ( $guru_cb_count_map['error'] ?? 0 ) ); ?></div>
		</div>
	</div>

	<div class="guru-cb-panel">
		<div class="guru-cb-panel-title">Recent events</div>
		<table class="widefat striped">
			<thead>
				<tr>
					<th>Type</th>
					<th>Meta</th>
					<th>Date</th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( (array) $guru_cb_rows as $guru_cb_r ) : ?>
					<tr>
						<td><?php echo esc_html( (string) $guru_cb_r['type'] ); ?></td>
						<td><code><?php echo esc_html( (string) $guru_cb_r['meta_json'] ); ?></code></td>
						<td><?php echo esc_html( (string) $guru_cb_r['created_at'] ); ?></td>
					</tr>
				<?php endforeach; ?>
				<?php if ( empty( $guru_cb_rows ) ) : ?>
					<tr><td colspan="3">No events yet.</td></tr>
				<?php endif; ?>
			</tbody>
		</table>

		<?php if ( $guru_cb_total_pages > 1 ) : ?>
			<div class="tablenav">
				<div class="tablenav-pages">
					<span class="displaying-num"><?php echo number_format( $guru_cb_total_rows ); ?> items</span>
					<?php
					echo wp_kses_post( paginate_links( array(
						'base'      => add_query_arg( 'paged', '%#%' ),
						'format'    => '',
						'prev_text' => __( '&laquo;', 'guru-chatbot' ),
						'next_text' => __( '&raquo;', 'guru-chatbot' ),
						'total'     => $guru_cb_total_pages,
						'current'   => $guru_cb_current_page,
					) ) );
					?>
				</div>
			</div>
		<?php endif; ?>
	</div>
</div>


