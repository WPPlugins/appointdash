<?php
/**
 * Legacy bootstrap for installs still activated as amtek-booking/amtek-booking.php.
 *
 * Canonical main file is appointdash.php. Intentionally has no plugin header
 * so WordPress does not list a duplicate plugin; it only exists so existing
 * active_plugins entries keep loading without a gap.
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/appointdash.php';

// Keep activate/deactivate working when WP still tracks the old basename.
register_activation_hook( __FILE__, array( \AmtekBooking\Core\Activator::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( \AmtekBooking\Core\Deactivator::class, 'deactivate' ) );
