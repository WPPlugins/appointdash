<?php
/**
 * Payment status badge partial.
 *
 * Booking rows store 'unpaid' by default (schema) while PaymentService writes 'pending'
 * once a ledger entry exists — both mean "nothing collected yet" and render the same.
 *
 * @var string     $status       appointdash_bookings.payment_status.
 * @var float|null $price_amount Booking price; null/0 means nothing is owed.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- View variables are extracted into this template's scope by View::render(); they are not globals. Functions and hooks here are prefixed.

$price_amount = $price_amount ?? null;

// Free bookings have nothing to collect, so a payment badge would only be noise.
if ( null === $price_amount || (float) $price_amount <= 0.0 ) {
	echo '<span class="appointdash-muted">&mdash;</span>';
	return;
}

$class = match ( $status ) {
	'paid'           => 'appointdash-badge--paid',
	'partially_paid' => 'appointdash-badge--partly-paid',
	'refunded'       => 'appointdash-badge--refunded',
	'failed'         => 'appointdash-badge--failed',
	default          => 'appointdash-badge--unpaid',
};

$label = match ( $status ) {
	'paid'           => __( 'Paid', 'appointdash' ),
	'partially_paid' => __( 'Partly paid', 'appointdash' ),
	'refunded'       => __( 'Refunded', 'appointdash' ),
	'failed'         => __( 'Failed', 'appointdash' ),
	default          => __( 'Unpaid', 'appointdash' ),
};
?>
<span class="appointdash-badge <?php echo esc_attr( $class ); ?>"><?php echo esc_html( $label ); ?></span>
