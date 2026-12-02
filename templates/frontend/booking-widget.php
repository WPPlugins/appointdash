<?php
/**
 * Booking widget shell template.
 *
 * @var string $dashboard_page_url Optional link to the customer dashboard.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- View variables are extracted into this template's scope by View::render(); they are not globals. Functions and hooks here are prefixed.

$dashboard_page_url = isset( $dashboard_page_url ) ? (string) $dashboard_page_url : '';
?>
<div
	id="appointdash-booking-widget"
	class="appointdash-widget"
	aria-live="polite"
	<?php if ( $dashboard_page_url ) : ?>
		data-dashboard-page-url="<?php echo esc_url( $dashboard_page_url ); ?>"
	<?php endif; ?>
>
	<div class="appointdash-widget__card">
		<div class="appointdash-widget__loader">
			<div class="appointdash-widget__spinner" aria-hidden="true"></div>
			<p><?php esc_html_e( 'Loading booking form…', 'appointdash' ); ?></p>
		</div>
	</div>
</div>
