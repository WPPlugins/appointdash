<?php
/**
 * Customer portal template.
 *
 * @var bool   $is_logged_in
 * @var string $login_url
 * @var string $logout_url
 * @var string $booking_page_url
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- View variables are extracted into this template's scope by View::render(); they are not globals. Functions and hooks here are prefixed.

$booking_page_url = isset( $booking_page_url ) ? (string) $booking_page_url : '';
?>
<div
	id="appointdash-customer-portal"
	class="appointdash-portal"
	data-logged-in="<?php echo $is_logged_in ? '1' : '0'; ?>"
	data-logout-url="<?php echo esc_url( $logout_url ); ?>"
	<?php if ( $booking_page_url ) : ?>
		data-booking-page-url="<?php echo esc_url( $booking_page_url ); ?>"
	<?php endif; ?>
>
	<div class="appointdash-portal__card">
		<div class="appointdash-portal__loader">
			<div class="appointdash-widget__spinner" aria-hidden="true"></div>
			<p><?php esc_html_e( 'Loading…', 'appointdash' ); ?></p>
		</div>
	</div>
</div>
