<?php
/**
 * Handles the customer's browser redirect back from checkout.
 *
 * Confirms (captures) the payment immediately on return, rather than waiting for the
 * gateway's async webhook — better UX (instant "Paid" instead of a few seconds' lag).
 * The webhook remains the source of truth for anything that happens outside this redirect
 * (delayed/async payment methods, refunds issued in the gateway dashboard, etc.); capturing
 * here is safe to repeat since PaymentGatewayInterface::capture() is idempotent.
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Frontend;

use AmtekBooking\Database\Repositories\BookingRepository;
use AmtekBooking\Database\Repositories\PaymentRepository;
use AmtekBooking\Database\Repositories\SettingsRepository;
use AmtekBooking\Domain\Payment\Gateways\StripeGateway;
use AmtekBooking\Domain\Payment\PaymentService;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class PaymentReturnController {

	public function register(): void {
		add_action( 'template_redirect', array( $this, 'maybe_handle' ) );
	}

	public function maybe_handle(): void {
		if ( isset( $_GET['appointdash_payment_cancelled'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$this->render_page(
				__( 'Payment cancelled', 'appointdash' ),
				$this->cancel_message()
			);
		}

		$gateway_id = isset( $_GET['appointdash_payment_return'] ) ? sanitize_key( wp_unslash( (string) $_GET['appointdash_payment_return'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$allowed    = array( 'stripe' );
		if ( ! in_array( $gateway_id, $allowed, true ) ) {
			return;
		}

		$payments = new PaymentRepository();
		$payment  = 'stripe' === $gateway_id ? $this->resolve_stripe_payment( $payments ) : null;

		if ( ! $payment || ! $this->return_grant_matches( $payment ) ) {
			$this->render_page(
				__( 'Payment not found', 'appointdash' ),
				__( 'We could not find this payment. If you completed checkout, it may still confirm shortly — check your booking for updated status.', 'appointdash' )
			);
		}

		// Only a still-pending payment is re-checked with the gateway. A refunded,
		// failed or cancelled payment is shown as-is and never overwritten here.
		if ( PaymentService::is_capturable( $payment ) ) {
			$gateway = null;
			if ( 'stripe' === $gateway_id ) {
				$gateway = new StripeGateway( $payments );
			}
			if ( $gateway ) {
				$gateway->capture( (int) $payment->id );
				( new PaymentService( $payments ) )->sync_payment_context( $payments->find( (int) $payment->id ) ?? $payment );
				$payment = $payments->find( (int) $payment->id );
			}
		}

		if ( $payment && 'succeeded' === (string) $payment->status ) {
			$this->render_page( __( 'Payment received', 'appointdash' ), $this->success_message( $payment ) );
		}

		$this->render_page(
			__( 'Payment processing', 'appointdash' ),
			__( 'Your payment is still processing. This page will not update automatically — please check back shortly or refresh in a minute.', 'appointdash' )
		);
	}

	/**
	 * Whether the return URL carries the signed grant minted for this payment.
	 *
	 * Gateway return URLs are cross-site redirects, often for guests, so a user
	 * nonce is not usable. The grant is an HMAC over the payment ID instead.
	 *
	 * @param object $payment appointdash_payments row.
	 */
	private function return_grant_matches( object $payment ): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified by HMAC below.
		$grant    = isset( $_GET['appointdash_return_grant'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['appointdash_return_grant'] ) ) : '';
		$expected = PaymentService::return_grant( (int) $payment->id );

		return '' !== $grant && '' !== $expected && hash_equals( $expected, $grant );
	}

	/**
	 * What to tell the customer when they leave checkout before paying.
	 */
	private function cancel_message(): string {

		return __( 'The payment was cancelled. No charge was made — you can try again from your booking confirmation.', 'appointdash' );
	}


	/**
	 * What a settled payment means for the customer, which depends on what it paid for.
	 *
	 * @param object $payment appointdash_payments row.
	 */
	private function success_message( object $payment ): string {
		$context_type = (string) ( $payment->context_type ?? PaymentRepository::CONTEXT_BOOKING );


		// A successful charge normally confirms the booking (see
		// PaymentService::confirm_paid_booking), but not always — the slot can have been
		// taken in the meantime — so read the booking back and let the copy follow its
		// actual status rather than claiming confirmation off the back of the charge.
		$booking = ( new BookingRepository() )->find( (int) $payment->booking_id );

		return $booking && 'confirmed' === (string) $booking->status
			? __( 'Thank you — your payment was successful and your booking is confirmed.', 'appointdash' )
			: __( 'Thank you — your payment was successful. Your booking is awaiting confirmation and we will email you once it is approved.', 'appointdash' );
	}

	/**
	 * @return object|null
	 */
	private function resolve_stripe_payment( PaymentRepository $payments ) {
		$session_id = isset( $_GET['session_id'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['session_id'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( '' === $session_id ) {
			return null;
		}

		return $payments->find_by_external_id( StripeGateway::ID, $session_id );
	}


	/**
	 * Where the result page's "Back to site" link points — the site home page unless the admin
	 * set one in Settings → Payments (typically the page holding the customer dashboard).
	 */
	private function return_url(): string {
		$url = trim( (string) ( new SettingsRepository() )->get( 'payment_return_url', '' ) );

		return '' !== $url ? $url : home_url( '/' );
	}

	private function render_page( string $title, string $message ): void {
		$return_url = $this->return_url();

		nocache_headers();
		header( 'Content-Type: text/html; charset=' . get_bloginfo( 'charset' ) );

		wp_register_style(
			'appointdash-payment-return',
			APPOINTDASH_ASSETS_URL . 'frontend/css/payment-return.css',
			array(),
			APPOINTDASH_VERSION
		);
		wp_enqueue_style( 'appointdash-payment-return' );
		?>
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php echo esc_html( $title ); ?></title>
		<?php wp_print_styles( 'appointdash-payment-return' ); ?>
</head>
<body>
	<h1><?php echo esc_html( $title ); ?></h1>
	<p><?php echo esc_html( $message ); ?></p>
	<a class="appointdash-home" href="<?php echo esc_url( $return_url ); ?>"><?php esc_html_e( '← Back to site', 'appointdash' ); ?></a>
</body>
</html>
		<?php
		exit;
	}
}
