<?php
/**
 * Common contract every payment gateway implementation must satisfy.
 *
 * Booking flow code talks to gateways only through this interface and the
 * PaymentGatewayRegistry, so it never branches on gateway type directly.
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Domain\Payment;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

interface PaymentGatewayInterface {

	/**
	 * Stable gateway key stored on appointdash_payments.gateway (e.g. "stripe", "manual").
	 */
	public function id(): string;

	/**
	 * Human-readable label for admin UI.
	 */
	public function label(): string;

	/**
	 * Whether this gateway is configured and usable right now (API keys set, etc.).
	 */
	public function is_available(): bool;

	/**
	 * Start a checkout for a booking and create the corresponding appointdash_payments row.
	 *
	 * @param array<string,mixed> $context Booking + amount context, e.g.
	 *                                      ['booking_id'=>int,'amount'=>float,'currency'=>string,'type'=>string].
	 * @return array<string,mixed> ['payment_id'=>int,'status'=>string,'checkout_url'=>?string].
	 */
	public function create_checkout( array $context ): array;

	/**
	 * Capture/confirm a previously created payment (e.g. webhook confirmation, manual confirm).
	 *
	 * @param array<string,mixed> $context Gateway-specific confirmation payload.
	 * @return array<string,mixed> ['status'=>string, ...gateway fields].
	 */
	public function capture( int $payment_id, array $context = array() ): array;

	/**
	 * Refund a payment, in full or in part.
	 *
	 * @param float|null           $amount  Null refunds the full remaining amount.
	 * @param array<string,mixed>  $context Gateway-specific context (e.g. reason).
	 * @return array<string,mixed> ['status'=>string, 'refund_payment_id'=>int, ...gateway fields].
	 */
	public function refund( int $payment_id, ?float $amount = null, array $context = array() ): array;

	/**
	 * Current gateway-side status for a payment (pending, succeeded, failed, refunded, partially_refunded).
	 */
	public function get_status( int $payment_id ): string;
}
