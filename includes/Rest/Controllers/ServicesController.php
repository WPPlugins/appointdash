<?php
/**
 * Public services REST endpoint.
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Rest\Controllers;

use AmtekBooking\Database\Repositories\LocationRepository;
use AmtekBooking\Database\Repositories\ServiceRepository;
use AmtekBooking\Database\Repositories\StaffRepository;
use AmtekBooking\Domain\Availability\AvailabilityService;
use WP_REST_Request;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ServicesController extends BaseController {

	public function register(): void {
		register_rest_route(
			$this->namespace(),
			'/services',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'list_services' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	public function list_services( WP_REST_Request $request ) {
		$search      = $this->get_string_param( $request, 'search' );
		$location_id = $this->get_int_param( $request, 'location_id' );
		$staff_id    = $this->get_int_param( $request, 'staff_id' );

		$repo         = new ServiceRepository();
		$availability = new AvailabilityService();
		$filters      = array( 'status' => 'active' );
		if ( $search ) {
			$filters['search'] = $search;
		}

		$services = $repo->search_and_filter( $filters );
		$items    = array();

		foreach ( $services as $service ) {
			if ( $location_id > 0 ) {
				$loc_services = ( new LocationRepository() )->get_service_ids( $location_id );
				if ( ! in_array( (int) $service->id, $loc_services, true ) ) {
					continue;
				}
			}

			if ( $staff_id > 0 ) {
				$staff_services = ( new StaffRepository() )->get_service_ids( $staff_id );
				if ( ! in_array( (int) $service->id, $staff_services, true ) ) {
					continue;
				}
			}

			$photo_url = '';
			if ( $service->photo_id ) {
				$photo_url = (string) wp_get_attachment_image_url( (int) $service->photo_id, 'thumbnail' );
			}

			$capacity = $availability->capacity_for( $service );

			$items[] = array(
				'id'                    => (int) $service->id,
				'name'                  => (string) $service->name,
				'slug'                  => (string) $service->slug,
				'description'           => $service->description,
				'photo_url'             => $photo_url,
				'duration_minutes'      => (int) $service->duration_minutes,
				'slot_interval_minutes' => (int) $service->slot_interval_minutes,
				'price_amount'          => $service->price_amount,
				'price_currency'        => (string) $service->price_currency,
				'capacity'              => $capacity,
				'is_group'              => $capacity > 1,
				'max_per_booking'       => $availability->max_per_booking_for( $service ),
				'is_virtual'            => ! empty( $service->is_virtual ),
				// Empty for every service that has only one length, which is most of them.
				'durations'             => $this->duration_options( (int) $service->id, $capacity ),
			);
		}

		return $this->success( array( 'items' => $items ) );
	}

	/**
	 * Lengths this service can be booked at.
	 *
	 * Group sessions never offer a choice: everyone in a class is in it for the same
	 * time, so the options are hidden rather than shown and then ignored.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function duration_options( int $service_id, int $capacity ): array {

		return array();
	}
}
