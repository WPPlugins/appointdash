<?php
/**
 * REST controller base.
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Rest\Controllers;

use AmtekBooking\Rest\RestServiceProvider;
use WP_REST_Request;
use WP_REST_Response;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

abstract class BaseController {

	protected function namespace(): string {
		return RestServiceProvider::active_namespace();
	}

	/**
	 * @param mixed $data Response data.
	 */
	protected function success( $data, int $status = 200 ): WP_REST_Response {
		return new WP_REST_Response( $data, $status );
	}

	protected function error( string $message, int $status = 400 ): WP_REST_Response {
		return new WP_REST_Response( array( 'message' => $message ), $status );
	}

	protected function get_int_param( WP_REST_Request $request, string $key, int $default = 0 ): int {
		return max( 0, (int) ( $request->get_param( $key ) ?? $default ) );
	}

	protected function get_string_param( WP_REST_Request $request, string $key, string $default = '' ): string {
		return sanitize_text_field( (string) ( $request->get_param( $key ) ?? $default ) );
	}
}
