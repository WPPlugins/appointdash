<?php
/**
 * Public staff REST endpoint.
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Rest\Controllers;

use AmtekBooking\Database\Repositories\LocationRepository;
use AmtekBooking\Database\Repositories\ServiceRepository;
use AmtekBooking\Database\Repositories\StaffRepository;
use WP_REST_Request;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class StaffController extends BaseController {

	public function register(): void {
		register_rest_route(
			$this->namespace(),
			'/staff',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'list_staff' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	public function list_staff( WP_REST_Request $request ) {
		$search      = $this->get_string_param( $request, 'search' );
		$location_id = $this->get_int_param( $request, 'location_id' );
		$service_id  = $this->get_int_param( $request, 'service_id' );

		$repo    = new StaffRepository();
		$filters = array( 'status' => 'active' );
		if ( $search ) {
			$filters['search'] = $search;
		}
		if ( $service_id > 0 ) {
			$filters['service_id'] = $service_id;
		}

		$staff_members = $repo->search_and_filter( $filters );
		$items         = array();

		foreach ( $staff_members as $member ) {
			if ( $location_id > 0 ) {
				$loc_staff = ( new LocationRepository() )->get_staff_ids( $location_id );
				if ( ! in_array( (int) $member->id, $loc_staff, true ) ) {
					continue;
				}
			}

			$photo_url = '';
			if ( $member->photo_id ) {
				$photo_url = (string) wp_get_attachment_image_url( (int) $member->photo_id, 'thumbnail' );
			}

			$items[] = array(
				'id'           => (int) $member->id,
				'display_name' => (string) $member->display_name,
				'bio'          => $member->bio,
				'photo_url'    => $photo_url,
				'service_ids'  => $repo->get_service_ids( (int) $member->id ),
			);
		}

		return $this->success( array( 'items' => $items ) );
	}
}
