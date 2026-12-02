<?php
/**
 * Public config REST endpoint.
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Rest\Controllers;

use AmtekBooking\Database\Repositories\LocationRepository;
use AmtekBooking\Database\Repositories\SettingsRepository;
use AmtekBooking\Support\Timezone;
use AmtekBooking\Support\WidgetAppearance;
use WP_REST_Request;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ConfigController extends BaseController {

	public function register(): void {
		register_rest_route(
			$this->namespace(),
			'/config',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_config' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	public function get_config( WP_REST_Request $request ) {
		$settings  = ( new SettingsRepository() )->all();
		$locations = ( new LocationRepository() )->search_and_filter( array( 'status' => 'active' ) );

		return $this->success(
			array(
				'business_name'              => $settings['business_name'],
				'default_timezone'           => $settings['default_timezone'],
				'timezone'                   => $settings['default_timezone'],
				'timezones'                  => Timezone::choices(),
				'default_currency'           => $settings['default_currency'],
				'cancellation_cutoff_hours'  => (int) $settings['cancellation_cutoff_hours'],
				'booking_approval_mode'      => (string) ( $settings['booking_approval_mode'] ?? 'manual' ),
				'date_format'                => $settings['date_format'],
				'time_format'                => $settings['time_format'],
				'week_starts_on'             => (int) $settings['week_starts_on'],
				'location_count'             => count( $locations ),
				'require_location_selection' => count( $locations ) > 0,
				'is_logged_in'               => is_user_logged_in(),
				'current_user_id'            => get_current_user_id(),
				'widget_step_order'          => WidgetAppearance::normalize_step_order(
					$settings['widget_step_order'] ?? WidgetAppearance::DEFAULT_STEP_ORDER
				),
			)
		);
	}
}
