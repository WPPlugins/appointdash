<?php
/**
 * Business-level switches for booking features.
 *
 * Separate from Modules on purpose: Modules answers "is this module installed",
 * this answers "does this business want it turned on". Both must say yes before
 * a feature is offered.
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Support;

use AmtekBooking\Database\Repositories\SettingsRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class BookingFeatures {

}
