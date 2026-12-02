<?php
/**
 * Manual / pay-later "gateway": no external API calls, admin-driven status only.
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Domain\Payment\Gateways;

use AmtekBooking\Database\Repositories\PaymentRepository;
use AmtekBooking\Domain\Payment\PaymentGatewayInterface;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ManualGateway implements PaymentGatewayInterface {

	public const ID = 'manual';

	private PaymentRepository $payments;

	public function __construct( ?PaymentRepository $payments = null ) {
		$this->payments = $payments ?? new PaymentRepository();
	}

	public function id(): string {
		return self::ID;
	}

	public function label(): string {
		return __( 'Pay later (manual)', 'appointdash' );
	}

	public function is_available(): bool {
		return true;
	}

	/**
	 * Records the booking as awaiting manual payment. No checkout URL, no capture happens here.
	 *
	 * @param array<string,mixed> $context
	 * @return array<string,mixed>
	 */
	public function create_checkout( array $context ): array {
		$payment_id = $this->payments->create(
			array(
				'booking_id'   => (int) ( $context['booking_id'] ?? 0 ),
				'context_type' => (string) ( $context['context_type'] ?? 'booking' ),
				'context_id'   => (int) ( $context['context_id'] ?? ( $context['booking_id'] ?? 0 ) ),
				'gateway'    => self::ID,
				'type'       => (string) ( $context['type'] ?? 'payment' ),
				'status'     => 'pending',
				'amount'     => (float) $context['amount'],
				'currency'   => (string) ( $context['currency'] ?? 'USD' ),
				'created_by' => $context['created_by'] ?? null,
			)
		);

		return array(
			'payment_id'   => $payment_id,
			'status'       => 'pending',
			'checkout_url' => null,
		);
	}

	/**
	 * Admin "mark as paid" — a local status flip, no gateway call.
	 *
	 * @param array<string,mixed> $context
	 * @return array<string,mixed>
	 */
	public function capture( int $payment_id, array $context = array() ): array {
		$this->payments->update_payment( $payment_id, array( 'status' => 'succeeded' ) );

		return array( 'status' => 'succeeded' );
	}

	/**
	 * Admin "mark as refunded" — a local status flip, no gateway call.
	 *
	 * @param array<string,mixed> $context
	 * @return array<string,mixed>
	 */
	public function refund( int $payment_id, ?float $amount = null, array $context = array() ): array {
		$payment = $this->payments->find( $payment_id );
		$refund_amount = $amount ?? ( $payment ? (float) $payment->amount : 0.0 );

		$refund_payment_id = $this->payments->create(
			array(
				'booking_id'        => $payment ? (int) $payment->booking_id : 0,
				'parent_payment_id' => $payment_id,
				'gateway'           => self::ID,
				'type'              => 'refund',
				'status'            => 'succeeded',
				'amount'            => $refund_amount,
				'currency'          => $payment ? (string) $payment->currency : 'USD',
				'created_by'        => $context['created_by'] ?? null,
			)
		);

		$new_status = $refund_amount >= ( ( $payment ? (float) $payment->amount : 0.0 ) - 0.01 ) ? 'refunded' : 'partially_refunded';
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
}
