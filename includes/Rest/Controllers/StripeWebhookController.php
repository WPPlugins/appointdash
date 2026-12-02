<?php
/**
 * Stripe webhook endpoint: async payment confirmation independent of the
 * customer's redirect-back to success_url (Milestone 05, Phase 5.2).
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Rest\Controllers;

use AmtekBooking\Database\Repositories\PaymentRepository;
use AmtekBooking\Domain\Payment\Gateways\StripeGateway;
use AmtekBooking\Domain\Payment\PaymentService;
use AmtekBooking\Integrations\Stripe\StripeApi;
use AmtekBooking\Support\Logger;
use WP_REST_Request;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class StripeWebhookController extends BaseController {

	public function register(): void {
		register_rest_route(
			$this->namespace(),
			'/stripe/webhook',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'handle' ),
				// Authenticated via Stripe-Signature verification inside handle(), not WP nonce/caps.
				'permission_callback' => '__return_true',
			)
		);
	}

	public function handle( WP_REST_Request $request ) {
		$api = new StripeApi();

		$payload   = $request->get_body();
		$signature = (string) $request->get_header( 'stripe-signature' );

		if ( ! StripeApi::verify_webhook_signature( $payload, $signature, $api->webhook_secret() ) ) {
			return $this->error( 'Invalid signature.', 400 );
		}

		$event = json_decode( $payload, true );
		if ( ! is_array( $event ) || empty( $event['type'] ) ) {
			return $this->error( 'Invalid payload.', 400 );
		}

		$type   = (string) $event['type'];
		$object = is_array( $event['data'] ?? null ) ? ( $event['data']['object'] ?? array() ) : array();

		switch ( $type ) {
			case 'checkout.session.completed':
			case 'checkout.session.async_payment_succeeded':
				$this->handle_checkout_completed( $object );
				break;

			case 'checkout.session.async_payment_failed':
				$this->handle_checkout_failed( $object );
				break;

			case 'charge.refunded':
				$this->handle_charge_refunded( $object );
				break;

			default:
				Logger::info( 'Stripe webhook event ignored', array( 'type' => $type ) );
				break;
		}

		return $this->success( array( 'received' => true ) );
	}

	/**
	 * @param array<string,mixed> $session Checkout Session object.
	 */
	private function handle_checkout_completed( array $session ): void {
		$session_id = (string) ( $session['id'] ?? '' );
		if ( '' === $session_id ) {
			return;
		}

		$payments = new PaymentRepository();
		$payment  = $payments->find_by_external_id( StripeGateway::ID, $session_id );

		if ( ! $payment ) {
			Logger::error( 'Stripe webhook: no local payment for session', array( 'session_id' => $session_id ) );
			return;
		}

		( new StripeGateway( $payments ) )->capture( (int) $payment->id, array( 'session' => $session ) );
		( new PaymentService( $payments ) )->sync_payment_context( $payments->find( (int) $payment->id ) ?? $payment );
	}

	/**
	 * @param array<string,mixed> $session Checkout Session object.
	 */
	private function handle_checkout_failed( array $session ): void {
		$session_id = (string) ( $session['id'] ?? '' );
		if ( '' === $session_id ) {
			return;
		}

		$payments = new PaymentRepository();
		$payment  = $payments->find_by_external_id( StripeGateway::ID, $session_id );

		// Only a pending payment can fail; never overwrite a paid or refunded one.
		if ( $payment && PaymentService::is_capturable( $payment ) ) {
			$payments->update_payment( (int) $payment->id, array( 'status' => 'failed' ) );
		}
	}

	/**
	 * Reflects refunds issued directly in the Stripe dashboard (outside our admin refund action).
	 *
	 * @param array<string,mixed> $charge Charge object.
	 */
	private function handle_charge_refunded( array $charge ): void {
		$payment_intent = (string) ( $charge['payment_intent'] ?? '' );
		if ( '' === $payment_intent ) {
			return;
		}

		$payments = new PaymentRepository();
		$payment  = $payments->find_by_meta_payment_intent( StripeGateway::ID, $payment_intent );

		if ( ! $payment || 'succeeded' !== (string) $payment->status ) {
			// Already reflected locally (our own refund flow updates status synchronously) or unknown payment.
			return;
		}

		$refunded_cents = (int) ( $charge['amount_refunded'] ?? 0 );
		$total_cents    = (int) ( $charge['amount'] ?? 0 );
		$status         = ( $total_cents > 0 && $refunded_cents >= $total_cents ) ? 'refunded' : 'partially_refunded';

		$payments->update_payment( (int) $payment->id, array( 'status' => $status ) );
		( new PaymentService( $payments ) )->sync_payment_context( $payments->find( (int) $payment->id ) ?? $payment );
	}
}
