<?php
/**
 * Booking-facing payment orchestration: resolves a gateway from the registry
 * and keeps appointdash_bookings.payment_status in sync with the appointdash_payments ledger.
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Domain\Payment;

use AmtekBooking\Database\Repositories\BookingRepository;
use AmtekBooking\Database\Repositories\CustomerRepository;
use AmtekBooking\Database\Repositories\PaymentRepository;
use AmtekBooking\Database\Repositories\ServiceRepository;
use AmtekBooking\Database\Repositories\SettingsRepository;
use AmtekBooking\Domain\Booking\BookingService;
use AmtekBooking\Support\DateTime as DateTimeHelper;
use AmtekBooking\Support\Secret;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound

class PaymentService {

	/**
	 * Build the payment service.
	 *
	 * An add-on that adds checkout contexts of its own supplies a subclass
	 * through the filter.
	 */
	public static function make(): self {
		/**
		 * Replace the payment service implementation.
		 *
		 * @param self|null $service Null to use this plugin's own.
		 */
		$service = apply_filters( 'appointdash_payment_service', null );

		return $service instanceof self ? $service : new self();
	}

	/** Booking-level payment status values this service writes. */
	public const STATUS_PENDING        = 'pending';
	public const STATUS_PAID           = 'paid';
	public const STATUS_PARTIALLY_PAID = 'partially_paid';
	public const STATUS_REFUNDED       = 'refunded';
	public const STATUS_FAILED         = 'failed';

	protected PaymentRepository $payments;

	protected BookingRepository $bookings;

	public function __construct( ?PaymentRepository $payments = null, ?BookingRepository $bookings = null ) {
		$this->payments = $payments ?? new PaymentRepository();
		$this->bookings = $bookings ?? new BookingRepository();
	}

	/**
	 * @throws \InvalidArgumentException When the gateway id is not registered.
	 */
	protected function gateway( string $gateway_id ): PaymentGatewayInterface {
		$gateway = PaymentGatewayRegistry::get( $gateway_id );

		if ( null === $gateway ) {
			throw new \InvalidArgumentException( esc_html( sprintf( 'Unknown payment gateway "%s".', $gateway_id ) ) );
		}

		return $gateway;
	}

	/**
	 * Start a checkout/payment record for a booking via the named gateway.
	 *
	 * @param array<string,mixed> $context ['booking_id'=>int,'amount'=>float,'currency'=>string,'type'=>string].
	 * @return array<string,mixed> Gateway create_checkout() result (includes 'payment_id').
	 */
	public function start_checkout( string $gateway_id, array $context ): array {
		$result = $this->gateway( $gateway_id )->create_checkout( $context );

		// Some checkout contexts are not tied to a single booking row.
		if ( ! empty( $context['booking_id'] ) ) {
			$this->sync_booking_status( (int) $context['booking_id'] );
		}

		return $result;
	}





	/**
	 * Unpredictable token for a gateway cancel URL.
	 *
	 * Bound to the checkout secret so the return handler can reopen
	 * only the checkout that was actually sent to the gateway.
	 */
	public static function cancel_grant( string $context, int $id, string $secret ): string {
		if ( $id <= 0 || '' === $secret ) {
			return '';
		}

		return Secret::sign( 'cancel', $context . '|' . $id . '|' . $secret );
	}

	/**
	 * Unpredictable token for a gateway return (success) URL.
	 *
	 * The return URL is a cross-site redirect from the gateway, often for a guest,
	 * so a user nonce cannot be used. This HMAC binds the URL to the one payment
	 * it was issued for, so a guessed or reused session/order ID is rejected.
	 */
	public static function return_grant( int $payment_id ): string {
		if ( $payment_id <= 0 ) {
			return '';
		}

		return Secret::sign( 'return', (string) $payment_id );
	}

	/**
	 * Whether a payment may still be confirmed by a capture.
	 *
	 * Only a pending payment can move to succeeded. A refunded, failed or
	 * cancelled payment must never be overwritten by a later capture.
	 *
	 * @param object $payment appointdash_payments row.
	 */
	public static function is_capturable( object $payment ): bool {
		return 'pending' === (string) $payment->status;
	}

	/**
	 * Gateways that can take a payment which is not tied to a single booking row.
	 *
	 * Manual is not a checkout: an in-person payment is recorded on the booking.
	 *
	 * @throws \InvalidArgumentException When the gateway cannot be used here.
	 */
	private function assert_context_gateway( string $gateway_id ): string {
		$gateway = PaymentGatewayRegistry::get( $gateway_id );

		$allowed = array( 'stripe' );
		if ( ! $gateway || ! $gateway->is_available() || ! in_array( $gateway_id, $allowed, true ) ) {
			throw new \InvalidArgumentException( esc_html__( 'That payment method is not available for this purchase.', 'appointdash' ) );
		}

		return $gateway_id;
	}



	/**
	 * Checkout line for a non-booking purchase, prefixed with the business name for
	 * the same reason booking checkouts are (see checkout_description()).
	 */
	private static function context_description( string $label ): string {
		$settings = ( new SettingsRepository() )->all();
		$business = trim( (string) ( $settings['business_name'] ?? '' ) );

		if ( '' === $business ) {
			$business = (string) get_bloginfo( 'name' );
		}

		if ( '' !== $business ) {
			$label = $business . ' — ' . $label;
		}

		return function_exists( 'mb_substr' ) ? mb_substr( $label, 0, 127 ) : substr( $label, 0, 127 );
	}

	/**
	 * Start checkout for a booking's outstanding balance (deposit on first capture when
	 * configured, unless $extra['full'] is truthy — see describe_next_charge()).
	 *
	 * @param array<string,mixed> $extra Optional overrides (created_by, full).
	 * @return array<string,mixed> Includes checkout_url when successful.
	 */
	public function start_booking_checkout( int $booking_id, string $gateway_id, array $extra = array() ): array {
		$booking = $this->bookings->find( $booking_id );
		if ( ! $booking ) {
			throw new \InvalidArgumentException( esc_html__( 'Booking not found.', 'appointdash' ) );
		}

		$gateway = PaymentGatewayRegistry::get( $gateway_id );
		if ( ! $gateway || ! $gateway->is_available() || 'manual' === $gateway_id ) {
			throw new \InvalidArgumentException( esc_html__( 'That payment method is not available.', 'appointdash' ) );
		}

		$remaining = $this->remaining_balance( $booking_id );
		if ( $remaining <= 0.01 ) {
			throw new \InvalidArgumentException( esc_html__( 'This booking has no outstanding balance.', 'appointdash' ) );
		}

		$customer = ( new CustomerRepository() )->find( (int) $booking->customer_id );
		$charge   = $this->describe_next_charge( $booking_id, ! empty( $extra['full'] ) );

		$context = array(
			'booking_id'       => $booking_id,
			'currency'         => (string) ( $booking->price_currency ?? 'USD' ),
			'customer_email'   => $customer->email ?? null,
			'recipient_email'  => $customer->email ?? null,
			'created_by'       => $extra['created_by'] ?? null,
			'amount'           => $charge['amount'],
			'type'             => $charge['is_deposit'] ? 'deposit' : ( $charge['has_prior_capture'] ? 'balance' : 'payment' ),
			'description'      => self::checkout_description( $booking, $charge ),
		);

		return $this->start_checkout( $gateway_id, $context );
	}

	/**
	 * The line describing this charge on the checkout page and the receipt.
	 *
	 * It leads with the service and the business name. A card statement showing an
	 * unfamiliar name is a chargeback waiting to happen. Kept inside the 127-character
	 * limit for checkout descriptions.
	 *
	 * @param object              $booking Booking row.
	 * @param array<string,mixed> $charge  Result of describe_next_charge().
	 */
	private static function checkout_description( object $booking, array $charge ): string {
		$service = ( new ServiceRepository() )->find( (int) $booking->service_id );
		$label   = $service && '' !== (string) $service->name
			? (string) $service->name
			: sprintf(
				/* translators: %d: booking ID */
				__( 'Booking #%d', 'appointdash' ),
				(int) $booking->id
			);

		if ( ! empty( $charge['is_deposit'] ) ) {
			$label .= ' — ' . __( 'Deposit', 'appointdash' );
		} elseif ( ! empty( $charge['has_prior_capture'] ) ) {
			$label .= ' — ' . __( 'Remaining balance', 'appointdash' );
		}

		$settings = ( new SettingsRepository() )->all();
		$business = trim( (string) ( $settings['business_name'] ?? '' ) );
		if ( '' === $business ) {
			$business = (string) get_bloginfo( 'name' );
		}
		if ( '' !== $business ) {
			$label = $business . ' — ' . $label;
		}

		return function_exists( 'mb_substr' ) ? mb_substr( $label, 0, 127 ) : substr( $label, 0, 127 );
	}

	/**
	 * What the NEXT checkout for this booking would charge — a deposit (first payment, service
	 * has a deposit configured) or the full remaining balance. Used both to size
	 * start_booking_checkout()'s charge and to tell the customer, before they click pay, whether
	 * a "pay in full instead" option should be offered.
	 *
	 * @param bool $force_full Skip the deposit branch and charge the full remaining balance.
	 * @return array{amount:float,is_deposit:bool,has_prior_capture:bool,deposit_available:bool}
	 */
	public function describe_next_charge( int $booking_id, bool $force_full = false ): array {
		$booking   = $this->bookings->find( $booking_id );
		$remaining = $this->remaining_balance( $booking_id );

		$has_prior_capture = false;
		foreach ( $this->payments->for_booking( $booking_id ) as $row ) {
			if ( 'refund' !== (string) $row->type && in_array( (string) $row->status, array( 'succeeded', 'refunded', 'partially_refunded' ), true ) ) {
				$has_prior_capture = true;
				break;
			}
		}

		$service           = $booking ? ( new ServiceRepository() )->find( (int) $booking->service_id ) : null;
		$deposit_available = false;
		$deposit_amount    = 0.0;

		if ( ! $has_prior_capture && $service
			&& 'none' !== (string) ( $service->deposit_type ?? 'none' ) ) {
			$deposit_amount = self::calculate_deposit_amount( $service, (float) ( $booking->price_amount ?? 0 ) );
			// Only a genuine "deposit now, rest later" choice when it's actually less than the
			// full amount — deposit_type=percentage at 100% (or a fixed deposit >= price) isn't.
			$deposit_available = $deposit_amount > 0.0 && $deposit_amount < $remaining - 0.01;
		}

		if ( $deposit_available && ! $force_full ) {
			return array(
				'amount'             => $deposit_amount,
				'is_deposit'         => true,
				'has_prior_capture'  => $has_prior_capture,
				'deposit_available'  => true,
			);
		}

		return array(
			'amount'             => $remaining,
			'is_deposit'         => false,
			'has_prior_capture'  => $has_prior_capture,
			'deposit_available'  => $deposit_available,
		);
	}

	/**
	 * Whether customers must pay online when a booking has a balance due.
	 * Default off = book now / pay later (current behavior).
	 */
	public function is_customer_payment_required(): bool {
		return (bool) ( new SettingsRepository() )->get( 'customer_payment_required', 0 );
	}

	/**
	 * Online gateways available for a booking (excludes manual).
	 *
	 * @return array<int,array{id:string,label:string,icon:string}>
	 */
	public function available_online_gateways(): array {
		$out = array();
		foreach ( PaymentGatewayRegistry::available() as $id => $gateway ) {
			if ( 'manual' === $id ) {
				continue;
			}
			$out[] = array(
				'id'    => $id,
				'label' => $gateway->label(),
				'icon'  => GatewayBranding::icon_svg( $id ),
			);
		}

		return $out;
	}

	/**
	 * Confirm/capture a payment (webhook, redirect-back, or manual confirm).
	 *
	 * @param array<string,mixed> $context
	 * @return array<string,mixed> Gateway capture() result.
	 */
	public function capture( string $gateway_id, int $payment_id, array $context = array() ): array {
		$result  = $this->gateway( $gateway_id )->capture( $payment_id, $context );
		$payment = $this->payments->find( $payment_id );

		if ( $payment ) {
			$this->sync_payment_context( $payment );
		}

		return $result;
	}

	/**
	 * Refund a payment in full or in part (gateway API when applicable).
	 *
	 * @param array<string,mixed> $context
	 * @return array<string,mixed> Gateway refund() result.
	 */
	public function refund( string $gateway_id, int $payment_id, ?float $amount = null, array $context = array() ): array {
		$result  = $this->gateway( $gateway_id )->refund( $payment_id, $amount, $context );
		$payment = $this->payments->find( $payment_id );

		if ( $payment ) {
			$this->sync_payment_context( $payment );
		}

		return $result;
	}

	/**
	 * Reflect a payment's outcome onto whatever it was paying for.
	 *
	 * @param object $payment Payment row.
	 */
	public function sync_payment_context( object $payment ): void {
		/**
		 * Handle a payment context this plugin does not own.
		 *
		 * An add-on that introduced its own context returns true once it has
		 * reacted, and the booking path below is skipped.
		 *
		 * @param bool   $handled Whether the context was dealt with.
		 * @param object $payment Payment row.
		 */
		if ( (bool) apply_filters( 'appointdash_sync_payment_context', false, $payment ) ) {
			return;
		}

		if ( ! empty( $payment->booking_id ) ) {
			$this->sync_booking_status( (int) $payment->booking_id );
		}
	}


	/**
	 * Recompute and persist appointdash_bookings.payment_status from the payment ledger for one booking.
	 */
	public function sync_booking_status( int $booking_id ): string {
		$booking = $this->bookings->find( $booking_id );
		$due     = $booking && null !== $booking->price_amount ? (float) $booking->price_amount : 0.0;
		$previous = $booking ? (string) ( $booking->payment_status ?? '' ) : '';

		$paid     = $this->payments->paid_total( $booking_id );
		$refunded = $this->payments->refunded_total( $booking_id );
		$net_paid = $paid - $refunded;

		$status = self::STATUS_PENDING;

		if ( $refunded > 0.0 && $net_paid <= 0.01 ) {
			$status = self::STATUS_REFUNDED;
		} elseif ( $due > 0.0 && $net_paid >= $due - 0.01 ) {
			$status = self::STATUS_PAID;
		} elseif ( $net_paid > 0.01 ) {
			$status = self::STATUS_PARTIALLY_PAID;
		}

		$this->bookings->update_booking( $booking_id, array( 'payment_status' => $status ) );

		if ( self::STATUS_PAID === $status || self::STATUS_PARTIALLY_PAID === $status ) {
			$this->confirm_paid_booking( $booking_id );
		}

		if ( $status !== $previous ) {
			$became_paid = ( self::STATUS_PAID === $status || self::STATUS_PARTIALLY_PAID === $status )
				&& ! in_array( $previous, array( self::STATUS_PAID, self::STATUS_PARTIALLY_PAID ), true );
			$balance_cleared = self::STATUS_PAID === $status && self::STATUS_PARTIALLY_PAID === $previous;

			if ( $became_paid || $balance_cleared ) {
				do_action( 'appointdash_after_booking_paid', $booking_id, $status );
			}
			if ( self::STATUS_REFUNDED === $status ) {
				do_action( 'appointdash_after_booking_refunded', $booking_id );
			}
		}

		return $status;
	}

	/**
	 * Confirm a still-pending booking once the customer has paid for it.
	 *
	 * Deliberately independent of the manual/automatic approval setting: once money has
	 * changed hands the customer has done their part, so the booking should not sit waiting
	 * for an admin. A deposit counts too — paying what checkout asked for is enough.
	 *
	 * BookingService::approve() is reused so the slot re-check, status log, confirmation
	 * hooks and approval email all still run. It no-ops safely when the booking is no longer
	 * pending, and leaves the booking pending (payment still recorded) if the slot was taken
	 * in the meantime, which an admin then resolves by hand.
	 */
	private function confirm_paid_booking( int $booking_id ): void {
		$booking = $this->bookings->find( $booking_id );

		if ( ! $booking || 'pending' !== (string) $booking->status ) {
			return;
		}

		( BookingService::make() )->approve( $booking_id, 0 );
	}

	/**
	 * Remaining balance still owed on a booking (never negative).
	 */
	public function remaining_balance( int $booking_id ): float {
		$booking = $this->bookings->find( $booking_id );
		$due     = $booking && null !== $booking->price_amount ? (float) $booking->price_amount : 0.0;

		$net_paid = $this->payments->paid_total( $booking_id ) - $this->payments->refunded_total( $booking_id );

		return max( 0.0, $due - $net_paid );
	}

	/**
	 * Deposit amount for a service's price. Returns 0 when deposits are not configured.
	 *
	 * @param object $service appointdash_services row (deposit_type, deposit_value).
	 */
	public static function calculate_deposit_amount( object $service, float $total_amount ): float {
		if ( $total_amount <= 0.0 ) {
			return 0.0;
		}

		$type  = (string) ( $service->deposit_type ?? 'none' );
		$value = (float) ( $service->deposit_value ?? 0 );

		$deposit = match ( $type ) {
			'percentage' => $total_amount * ( max( 0.0, min( 100.0, $value ) ) / 100 ),
			'fixed'      => $value,
			default      => 0.0,
		};

		return round( max( 0.0, min( $total_amount, $deposit ) ), 2 );
	}
}
