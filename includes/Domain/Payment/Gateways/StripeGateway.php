<?php
/**
 * Stripe payment gateway: Checkout Sessions, webhook-confirmed capture, and
 * refunds. Free-plan gateway per product decision.
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Domain\Payment\Gateways;

use AmtekBooking\Database\Repositories\PaymentRepository;
use AmtekBooking\Domain\Payment\PaymentGatewayInterface;
use AmtekBooking\Domain\Payment\PaymentService;
use AmtekBooking\Integrations\Stripe\StripeApi;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class StripeGateway implements PaymentGatewayInterface {

	public const ID = 'stripe';

	private PaymentRepository $payments;

	private StripeApi $api;

	public function __construct( ?PaymentRepository $payments = null, ?StripeApi $api = null ) {
		$this->payments = $payments ?? new PaymentRepository();
		$this->api      = $api ?? new StripeApi();
	}

	public function id(): string {
		return self::ID;
	}

	public function label(): string {
		return __( 'Stripe', 'appointdash' );
	}

	public function is_available(): bool {
		return $this->api->is_configured() && $this->api->is_enabled();
	}

	/**
	 * Creates a Stripe Checkout Session tied to a booking.
	 *
	 * @param array<string,mixed> $context ['booking_id'=>int,'amount'=>float,'currency'=>string,'type'=>string,
	 *                                      'description'=>?string,'customer_email'=>?string,
	 *                                      'success_url'=>?string,'cancel_url'=>?string,'created_by'=>?int].
	 * @return array<string,mixed>
	 */
	public function create_checkout( array $context ): array {
		$booking_id = (int) $context['booking_id'];
		$amount     = (float) $context['amount'];
		$currency   = strtolower( (string) ( $context['currency'] ?? 'usd' ) );

		$payment_id = $this->payments->create(
			array(
				'booking_id'   => $booking_id,
				'context_type' => (string) ( $context['context_type'] ?? 'booking' ),
				'context_id'   => (int) ( $context['context_id'] ?? $booking_id ),
				'gateway'    => self::ID,
				'type'       => (string) ( $context['type'] ?? 'payment' ),
				'status'     => 'pending',
				'amount'     => $amount,
				'currency'   => strtoupper( $currency ),
				'created_by' => $context['created_by'] ?? null,
			)
		);

		if ( ! $this->api->is_configured() ) {
			$this->payments->update_payment( $payment_id, array( 'status' => 'failed' ) );
			return array(
				'payment_id'   => $payment_id,
				'status'       => 'failed',
				'checkout_url' => null,
				'error'        => __( 'Stripe is not configured — add a secret key in Settings → Payments.', 'appointdash' ),
			);
		}

		$params = array(
			'mode'                 => 'payment',
			'client_reference_id'  => (string) $booking_id,
			'success_url'          => (string) ( $context['success_url'] ?? self::default_return_url( $booking_id ) . '&appointdash_return_grant=' . PaymentService::return_grant( (int) $payment_id ) . '&session_id={CHECKOUT_SESSION_ID}' ),
			'cancel_url'           => (string) ( $context['cancel_url'] ?? home_url( '/?appointdash_payment_cancelled=1&booking=' . $booking_id ) ),
			'line_items'           => array(
				array(
					'quantity'   => 1,
					'price_data' => array(
						'currency'    => $currency,
						'unit_amount' => self::to_minor_units( $amount ),
						'product_data' => array(
							'name' => (string) ( $context['description'] ?? sprintf(
								/* translators: %d: booking ID */
								__( 'Booking #%d', 'appointdash' ),
								$booking_id
							) ),
						),
					),
				),
			),
			'metadata'             => array(
				'booking_id' => (string) $booking_id,
				'payment_id' => (string) $payment_id,
			),
		);

		if ( ! empty( $context['customer_email'] ) ) {
			$params['customer_email'] = sanitize_email( (string) $context['customer_email'] );
		}

		$session = $this->api->post( 'checkout/sessions', $params );

		if ( null === $session && self::is_managed_payments_error( $this->api->last_error() ) ) {
			// Stripe enables Managed Payments by default on newer accounts, and it rejects any
			// line item without a product tax code. Its eligible codes cover digital goods, not
			// in-person services, so the fix is to opt this session out rather than to invent a
			// tax code and quietly enrol the business in Stripe-as-merchant-of-record. The param
			// only exists on recent API versions and we pin none, so it is sent on retry alone —
			// older accounts never see it and never get "Received unknown parameter".
			$params['managed_payments'] = array( 'enabled' => 'false' );
			$session                    = $this->api->post( 'checkout/sessions', $params );
		}

		if ( null === $session || empty( $session['id'] ) ) {
			$this->payments->update_payment( $payment_id, array( 'status' => 'failed' ) );
			return array(
				'payment_id'   => $payment_id,
				'status'       => 'failed',
				'checkout_url' => null,
				'error'        => $this->api->last_error(),
			);
		}

		$this->payments->update_payment(
			$payment_id,
			array(
				'external_id'   => (string) $session['id'],
				'checkout_url'  => (string) ( $session['url'] ?? '' ),
				'meta'          => array( 'payment_intent' => $session['payment_intent'] ?? null ),
			)
		);

		return array(
			'payment_id'   => $payment_id,
			'status'       => 'pending',
			'checkout_url' => (string) ( $session['url'] ?? '' ),
		);
	}

	/**
	 * Detects Stripe's Managed Payments rejection, which arrives as a generic invalid-request
	 * error naming the missing product tax code rather than a distinct error code.
	 */
	private static function is_managed_payments_error( string $error ): bool {
		$error = strtolower( $error );

		return false !== strpos( $error, 'managed payments' )
			|| false !== strpos( $error, 'managed_payments' )
			|| false !== strpos( $error, 'tax_code' );
	}

	/**
	 * Confirms a payment from a webhook event or by re-checking the Checkout Session.
	 *
	 * @param array<string,mixed> $context ['session'=>array] pre-fetched webhook Checkout Session object, optional.
	 * @return array<string,mixed>
	 */
	public function capture( int $payment_id, array $context = array() ): array {
		$payment = $this->payments->find( $payment_id );
		if ( ! $payment ) {
			return array( 'status' => 'failed' );
		}

		// Never let a capture overwrite a refunded/failed/cancelled payment.
		if ( ! PaymentService::is_capturable( $payment ) ) {
			return array( 'status' => (string) $payment->status );
		}

		$session = $context['session'] ?? $this->api->get( 'checkout/sessions/' . rawurlencode( (string) $payment->external_id ) );

		if ( null === $session ) {
			return array( 'status' => (string) $payment->status );
		}

		$paid = 'paid' === ( $session['payment_status'] ?? '' );
		$status = $paid ? 'succeeded' : 'pending';

		$this->payments->update_payment(
			$payment_id,
			array(
				'status' => $status,
				'meta'   => array( 'payment_intent' => $session['payment_intent'] ?? null ),
			)
		);

		return array( 'status' => $status );
	}

	/**
	 * Refunds a Stripe payment in full or in part via the Refunds API.
	 *
	 * @param array<string,mixed> $context
	 * @return array<string,mixed>
	 */
	public function refund( int $payment_id, ?float $amount = null, array $context = array() ): array {
		$payment = $this->payments->find( $payment_id );
		if ( ! $payment ) {
			return array( 'status' => 'failed' );
		}

		$payment_intent = $this->resolve_payment_intent( $payment );
		if ( '' === $payment_intent ) {
			return array( 'status' => 'failed' );
		}

		$params = array( 'payment_intent' => $payment_intent );
		if ( null !== $amount ) {
			$params['amount'] = self::to_minor_units( $amount );
		}
		if ( ! empty( $context['reason'] ) ) {
			$params['reason'] = (string) $context['reason'];
		}

		$refund = $this->api->post( 'refunds', $params );

		if ( null === $refund || empty( $refund['id'] ) ) {
			return array( 'status' => 'failed' );
		}

		$refunded_amount   = isset( $refund['amount'] ) ? ( (float) $refund['amount'] ) / 100 : ( $amount ?? (float) $payment->amount );
		$refund_payment_id = $this->payments->create(
			array(
				'booking_id'        => (int) $payment->booking_id,
				'parent_payment_id' => $payment_id,
				'gateway'           => self::ID,
				'type'              => 'refund',
				'status'            => 'succeeded',
				'amount'            => $refunded_amount,
				'currency'          => (string) $payment->currency,
				'external_id'       => (string) $refund['id'],
				'created_by'        => $context['created_by'] ?? null,
			)
		);

		$already_refunded = $this->payments->refunded_total( (int) $payment->booking_id );
		$new_status        = $already_refunded >= ( (float) $payment->amount - 0.01 ) ? 'refunded' : 'partially_refunded';

		$this->payments->update_payment( $payment_id, array( 'status' => $new_status ) );

		return array(
			'status'            => $new_status,
			'refund_payment_id' => $refund_payment_id,
		);
	}

	public function get_status( int $payment_id ): string {
		$payment = $this->payments->find( $payment_id );

		return $payment ? (string) $payment->status : 'pending';
	}

	/**
	 * @param object $payment appointdash_payments row.
	 */
	private function resolve_payment_intent( object $payment ): string {
		$meta = ! empty( $payment->meta ) ? json_decode( (string) $payment->meta, true ) : array();
		if ( is_array( $meta ) && ! empty( $meta['payment_intent'] ) ) {
			return (string) $meta['payment_intent'];
		}

		if ( '' === (string) $payment->external_id ) {
			return '';
		}

		$session = $this->api->get( 'checkout/sessions/' . rawurlencode( (string) $payment->external_id ) );

		return ! empty( $session['payment_intent'] ) ? (string) $session['payment_intent'] : '';
	}

	private static function to_minor_units( float $amount ): int {
		return (int) round( $amount * 100 );
	}

	/**
	 * Base return URL consumed by Frontend\PaymentReturnController on redirect back from Stripe
	 * Checkout. Built via string concat (not add_query_arg) so the literal Stripe placeholder
	 * appended by the caller isn't URL-encoded.
	 */
	private static function default_return_url( int $booking_id ): string {
		return home_url( '/?appointdash_payment_return=stripe&booking=' . $booking_id );
	}
}
