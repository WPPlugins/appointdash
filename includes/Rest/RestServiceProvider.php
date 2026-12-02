<?php
/**
 * REST API service provider.
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Rest;

use AmtekBooking\Rest\Controllers\AdminBookingsController;
use AmtekBooking\Rest\Controllers\AvailabilityController;
use AmtekBooking\Rest\Controllers\BookingsController;
use AmtekBooking\Rest\Controllers\ConfigController;
use AmtekBooking\Rest\Controllers\CustomerBookingsController;
use AmtekBooking\Rest\Controllers\CustomerPaymentsController;
use AmtekBooking\Rest\Controllers\CustomersController;
use AmtekBooking\Rest\Controllers\LocationsController;
use AmtekBooking\Rest\Controllers\ServicesController;
use AmtekBooking\Rest\Controllers\StaffController;
use AmtekBooking\Rest\Controllers\StripeWebhookController;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class RestServiceProvider {

	public const NAMESPACE = 'appointdash/v1';

	/**
	 * The namespace used before the plugin was renamed. Stripe stores the webhook
	 * URL on their side, so endpoints created under the old namespace keep resolving —
	 * only the webhook controllers are mirrored here, everything else builds its URL from
	 * NAMESPACE at runtime and needs no alias.
	 */
	public const LEGACY_NAMESPACE = 'amtek-booking/v1';

	/**
	 * Namespace the controller currently being registered should use.
	 */
	private static string $active_namespace = self::NAMESPACE;

	public static function active_namespace(): string {
		return self::$active_namespace;
	}

	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	public function register_routes(): void {
		( new ConfigController() )->register();
		( new LocationsController() )->register();
		( new ServicesController() )->register();
		( new StaffController() )->register();
		( new AvailabilityController() )->register();
		( new CustomersController() )->register();
		( new BookingsController() )->register();
		( new CustomerBookingsController() )->register();
		( new CustomerPaymentsController() )->register();
		( new AdminBookingsController() )->register();
		( new StripeWebhookController() )->register();

		/**
		 * Register REST routes belonging to an add-on.
		 *
		 * @param string $namespace This plugin's REST namespace.
		 */
		do_action( 'appointdash_register_rest_routes', self::NAMESPACE );

		self::$active_namespace = self::LEGACY_NAMESPACE;
		( new StripeWebhookController() )->register();
		self::$active_namespace = self::NAMESPACE;
	}

	/**
	 * @param class-string $class Controller class with register().
	 * @return bool True when the controller class was found and registered.
	 */
	private function maybe_register( string $class ): bool {
		if ( ! class_exists( $class, true ) ) {
			return false;
		}
		( new $class() )->register();

		return true;
	}

}
