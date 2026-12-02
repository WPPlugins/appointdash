<?php
/**
 * Registry of available payment gateway implementations.
 *
 * Gateways register themselves once at boot; the booking-payment flow
 * resolves the gateway to use by id and never branches on gateway type.
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Domain\Payment;

use AmtekBooking\Domain\Payment\Gateways\ManualGateway;
use AmtekBooking\Domain\Payment\Gateways\StripeGateway;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound

final class PaymentGatewayRegistry {

	/**
	 * @var array<string,PaymentGatewayInterface>
	 */
	private static array $gateways = array();

	private static bool $booted = false;

	private static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;

		// Free built-ins — always registered here so Free never depends on hook order.
		self::register( new ManualGateway() );
		self::register( new StripeGateway() );

		/**
		 * Register additional payment gateways.
		 * Stripe/manual are registered above as Free built-ins.
		 *
		 * @param PaymentGatewayRegistry $registry This registry.
		 */
		do_action( 'appointdash_register_payment_gateways', new self() );
	}

	public static function register( PaymentGatewayInterface $gateway ): void {
		self::$gateways[ $gateway->id() ] = $gateway;
	}

	public static function get( string $id ): ?PaymentGatewayInterface {
		self::boot();

		return self::$gateways[ $id ] ?? null;
	}

	public static function has( string $id ): bool {
		return null !== self::get( $id );
	}

	/**
	 * @return array<string,PaymentGatewayInterface>
	 */
	public static function all(): array {
		self::boot();

		return self::$gateways;
	}

	/**
	 * Gateways that are currently configured and usable.
	 *
	 * @return array<string,PaymentGatewayInterface>
	 */
	public static function available(): array {
		return array_filter(
			self::all(),
			static fn ( PaymentGatewayInterface $gateway ): bool => $gateway->is_available()
		);
	}
}
