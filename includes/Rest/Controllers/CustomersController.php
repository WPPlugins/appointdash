<?php
/**
 * Customer auth and profile REST endpoints.
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Rest\Controllers;

use AmtekBooking\Domain\Customer\CustomerService;
use AmtekBooking\Rest\RestServiceProvider;
use AmtekBooking\Support\SpamGuard;
use WP_REST_Request;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class CustomersController extends BaseController {

	public function register(): void {
		add_filter( 'rest_authentication_errors', array( $this, 'allow_public_auth_routes' ), 101 );

		register_rest_route(
			$this->namespace(),
			'/customers/register',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'register_customer' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			$this->namespace(),
			'/customers/login',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'login_customer' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			$this->namespace(),
			'/customer/profile',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'get_profile' ),
					'permission_callback' => array( $this, 'require_logged_in' ),
				),
				array(
					'methods'             => array( 'PUT', 'POST' ),
					'callback'            => array( $this, 'update_profile' ),
					'permission_callback' => array( $this, 'require_logged_in' ),
				),
			)
		);
	}

	public function require_logged_in(): bool {
		return is_user_logged_in();
	}

	/**
	 * Allow register/login even when a stale logged-in cookie + old nonce would
	 * otherwise trigger WordPress's "Cookie check failed" REST error.
	 *
	 * @param mixed $result Auth result from earlier handlers.
	 * @return mixed
	 */
	public function allow_public_auth_routes( $result ) {
		if ( ! is_wp_error( $result ) || 'rest_cookie_invalid_nonce' !== $result->get_error_code() ) {
			return $result;
		}

		$route = $this->current_rest_route();
		$prefix = '/' . RestServiceProvider::NAMESPACE . '/customers/';
		if ( in_array( $route, array( $prefix . 'register', $prefix . 'login' ), true ) ) {
			// The nonce did not match, so do not act as the cookie's user. Register
			// and login only need an anonymous request; they set their own user.
			wp_set_current_user( 0 );
			return true;
		}

		return $result;
	}

	private function current_rest_route(): string {
		$rest = $GLOBALS['wp']->query_vars['rest_route'] ?? '';
		if ( is_string( $rest ) && '' !== $rest ) {
			return untrailingslashit( $rest );
		}

		$uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$pattern = '#(/' . preg_quote( RestServiceProvider::NAMESPACE, '#' ) . '/customers/(?:register|login))#';
		if ( preg_match( $pattern, $uri, $matches ) ) {
			return $matches[1];
		}

		return '';
	}

	public function register_customer( WP_REST_Request $request ) {
		$guard = SpamGuard::assert_allowed( 'register', $request );
		if ( is_wp_error( $guard ) ) {
			return $this->error( $guard->get_error_message(), (int) ( $guard->get_error_data()['status'] ?? 422 ) );
		}
		SpamGuard::hit( 'register' );

		$settings = new \AmtekBooking\Database\Repositories\SettingsRepository();
		$result   = ( new CustomerService() )->register(
			array(
				'first_name'        => $this->get_string_param( $request, 'first_name' ),
				'last_name'         => $this->get_string_param( $request, 'last_name' ),
				'email'             => sanitize_email( (string) $request->get_param( 'email' ) ),
				'password'          => (string) $request->get_param( 'password' ),
				'password_confirm'  => (string) $request->get_param( 'password_confirm' ),
				'phone'             => $this->get_string_param( $request, 'phone' ),
				'timezone'          => $this->get_string_param(
					$request,
					'timezone',
					(string) $settings->get( 'default_timezone', 'America/New_York' )
				),
			)
		);

		if ( ! $result['success'] ) {
			return $this->error( implode( ' ', $result['errors'] ?? array() ), 422 );
		}

		// Log the new customer in with the password they just chose.
		$user = get_userdata( (int) $result['wp_user_id'] );
		if ( $user ) {
			( new CustomerService() )->sign_in( (string) $user->user_login, (string) $request->get_param( 'password' ) );
		}

		return $this->success(
			array(
				'customer_id' => $result['customer_id'],
				'user_id'     => $result['wp_user_id'],
			),
			201
		);
	}

	public function login_customer( WP_REST_Request $request ) {
		$guard = SpamGuard::assert_allowed( 'login', $request );
		if ( is_wp_error( $guard ) ) {
			return $this->error( $guard->get_error_message(), (int) ( $guard->get_error_data()['status'] ?? 422 ) );
		}
		SpamGuard::hit( 'login' );

		$result = ( new CustomerService() )->login(
			sanitize_email( (string) $request->get_param( 'email' ) ),
			(string) $request->get_param( 'password' )
		);

		if ( ! $result['success'] ) {
			return $this->error( implode( ' ', $result['errors'] ?? array() ), 422 );
		}

		return $this->success(
			array(
				'customer_id' => $result['customer_id'],
				'user_id'     => $result['wp_user_id'],
			)
		);
	}

	public function get_profile( WP_REST_Request $request ) {
		$profile = ( new CustomerService() )->get_profile_for_current_user();
		if ( ! $profile ) {
			return $this->error( __( 'Customer profile not found.', 'appointdash' ), 404 );
		}

		return $this->success( $profile );
	}

	public function update_profile( WP_REST_Request $request ) {
		$settings = new \AmtekBooking\Database\Repositories\SettingsRepository();
		$result   = ( new CustomerService() )->update_profile(
			array(
				'first_name' => $this->get_string_param( $request, 'first_name' ),
				'last_name'  => $this->get_string_param( $request, 'last_name' ),
				'email'      => sanitize_email( (string) $request->get_param( 'email' ) ),
				'phone'      => $this->get_string_param( $request, 'phone' ),
				'timezone'   => $this->get_string_param(
					$request,
					'timezone',
					(string) $settings->get( 'default_timezone', 'America/New_York' )
				),
			)
		);

		if ( ! $result['success'] ) {
			return $this->error( implode( ' ', $result['errors'] ?? array() ), 422 );
		}

		return $this->success( $result['profile'] ?? array() );
	}
}
