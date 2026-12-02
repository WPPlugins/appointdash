<?php
/**
 * Public locations REST endpoint.
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Rest\Controllers;

use AmtekBooking\Database\Repositories\LocationRepository;
use WP_REST_Request;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class LocationsController extends BaseController {

	public function register(): void {
		register_rest_route(
			$this->namespace(),
			'/locations',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'list_locations' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	public function list_locations( WP_REST_Request $request ) {
		$search = $this->get_string_param( $request, 'search' );
		$repo   = new LocationRepository();

		$filters = array( 'status' => 'active' );
		if ( $search ) {
			$filters['search'] = $search;
		}

		$locations = $repo->search_and_filter( $filters );
		$items     = array();

		foreach ( $locations as $loc ) {
			$items[] = array(
				'id'             => (int) $loc->id,
				'name'           => (string) $loc->name,
				'slug'           => (string) $loc->slug,
				'address_line_1' => $loc->address_line_1,
				'city'           => $loc->city,
				'state'          => $loc->state,
				'timezone'       => $loc->timezone,
			);
		}

		return $this->success( array( 'items' => $items ) );
	}
}
