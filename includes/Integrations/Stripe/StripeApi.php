<?php
/**
 * Thin wrapper over the Stripe REST API (no vendored SDK — see project conventions
 * the same wp_remote_* pattern used by the other remote clients).
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Integrations\Stripe;

use AmtekBooking\Database\Repositories\SettingsRepository;
use AmtekBooking\Support\Encryption;
use AmtekBooking\Support\Logger;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class StripeApi {

	private const BASE_URL = 'https://api.stripe.com/v1/';

	private SettingsRepository $settings;

	/**
	 * Message from the last failed request, surfaced to admins/customers so a rejected
	 * checkout says *why* instead of a generic "could not start checkout".
	 */
	private string $last_error = '';

	public function __construct( ?SettingsRepository $settings = null ) {
		$this->settings = $settings ?? new SettingsRepository();
	}

	public function last_error(): string {
		return $this->last_error;
	}

	public function mode(): string {
		$mode = (string) $this->settings->get( 'stripe_mode', 'test' );
		return 'live' === $mode ? 'live' : 'test';
	}

	public function publishable_key(): string {
		return (string) $this->settings->get( 'stripe_publishable_key', '' );
	}

	public function secret_key(): string {
		$encrypted = (string) $this->settings->get( 'stripe_secret_key_encrypted', '' );
		return '' !== $encrypted ? Encryption::decrypt( $encrypted ) : '';
	}

	public function webhook_secret(): string {
		$encrypted = (string) $this->settings->get( 'stripe_webhook_secret_encrypted', '' );
		return '' !== $encrypted ? Encryption::decrypt( $encrypted ) : '';
	}

	public function is_configured(): bool {
		return '' !== $this->secret_key();
	}

	/**
	 * Admin on/off switch, independent of whether keys are saved — lets an admin keep keys
	 * on file but hide Stripe as a payment option without deleting them.
	 */
	public function is_enabled(): bool {
		return (bool) $this->settings->get( 'stripe_enabled', 1 );
	}

	/**
	 * @param array<string,mixed> $params Form params; nested arrays are expanded Stripe-style (line_items[0][...]).
	 * @return array<string,mixed>|null Decoded response body, or null on transport/API error.
	 */
	public function post( string $path, array $params ): ?array {
		return $this->request( 'POST', $path, $params );
	}

	/**
	 * @return array<string,mixed>|null
	 */
	public function get( string $path, array $params = array() ): ?array {
		return $this->request( 'GET', $path, $params );
	}

	/**
	 * @param array<string,mixed> $params
	 * @return array<string,mixed>|null
	 */
	private function request( string $method, string $path, array $params ): ?array {
		$this->last_error = '';

		$secret_key = $this->secret_key();
		if ( '' === $secret_key ) {
			$this->last_error = __( 'Stripe is not configured — add a secret key in Settings → Payments.', 'appointdash' );
			Logger::error( 'Stripe API call attempted without a configured secret key.' );
			return null;
		}

		$url  = self::BASE_URL . ltrim( $path, '/' );
		$args = array(
			'method'  => $method,
			'timeout' => 20,
			'headers' => array(
				'Authorization' => 'Basic ' . base64_encode( $secret_key . ':' ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- HTTP Basic auth header required by the Stripe API.
				'Content-Type'  => 'application/x-www-form-urlencoded',
			),
		);

		if ( 'GET' === $method ) {
			if ( ! empty( $params ) ) {
				$url .= '?' . http_build_query( $params, '', '&', PHP_QUERY_RFC3986 );
			}
			$response = wp_remote_get( $url, $args );
		} else {
			$args['body'] = http_build_query( $params, '', '&', PHP_QUERY_RFC3986 );
			$response      = wp_remote_post( $url, $args );
		}

		if ( is_wp_error( $response ) ) {
			$this->last_error = $response->get_error_message();
			Logger::error( 'Stripe API transport error', array( 'path' => $path, 'error' => $this->last_error ) );
			return null;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		$body = is_array( $body ) ? $body : array();

		if ( $code < 200 || $code >= 300 ) {
			$this->last_error = (string) ( $body['error']['message'] ?? '' );
			if ( '' === $this->last_error ) {
				$this->last_error = sprintf(
					/* translators: %d: HTTP status code */
					__( 'Stripe returned HTTP %d.', 'appointdash' ),
					$code
				);
			}
			Logger::error(
				'Stripe API rejected request',
				array(
					'path'  => $path,
					'code'  => $code,
					'error' => $this->last_error,
				)
			);
			return null;
		}

		return $body;
	}

	/**
	 * Creates a webhook endpoint pointed at $url via the Stripe API, or leaves an existing one
	 * with the same URL untouched (Stripe only returns the signing secret at creation time, so an
	 * existing endpoint's secret can't be re-fetched — the admin must already have it saved, or
	 * delete the endpoint in the Stripe dashboard and let this create a fresh one).
	 *
	 * @param string[] $events Stripe event types to subscribe to.
	 * @return array{status:string,secret?:string,message?:string}
	 */
	public function sync_webhook_endpoint( string $url, array $events ): array {
		$existing = $this->get( 'webhook_endpoints', array( 'limit' => 100 ) );
		if ( null === $existing ) {
			return array( 'status' => 'error', 'message' => __( 'Could not reach Stripe to check existing webhooks.', 'appointdash' ) );
		}

		foreach ( (array) ( $existing['data'] ?? array() ) as $endpoint ) {
			if ( is_array( $endpoint ) && ( $endpoint['url'] ?? '' ) === $url ) {
				return array(
					'status'  => 'exists',
					'message' => __( 'A Stripe webhook endpoint for this URL already exists. If you don’t have its signing secret saved, delete it in the Stripe Dashboard and try again.', 'appointdash' ),
				);
			}
		}

		$created = $this->post(
			'webhook_endpoints',
			array(
				'url'            => $url,
				'enabled_events' => $events,
			)
		);

		if ( null === $created || empty( $created['id'] ) || empty( $created['secret'] ) ) {
			return array( 'status' => 'error', 'message' => __( 'Stripe did not return a webhook endpoint. Check that your secret key has permission to manage webhooks.', 'appointdash' ) );
		}

		return array( 'status' => 'created', 'secret' => (string) $created['secret'] );
	}

	/**
	 * Verify a Stripe-Signature webhook header against the raw request body.
	 *
	 * @see https://docs.stripe.com/webhooks#verify-manually
	 */
	public static function verify_webhook_signature( string $payload, string $signature_header, string $secret, int $tolerance_seconds = 300 ): bool {
		if ( '' === $secret || '' === $signature_header ) {
			return false;
		}

		$timestamp = '';
		$signatures = array();

		foreach ( explode( ',', $signature_header ) as $part ) {
			$pair = explode( '=', trim( $part ), 2 );
			if ( 2 !== count( $pair ) ) {
				continue;
			}
			if ( 't' === $pair[0] ) {
				$timestamp = $pair[1];
			} elseif ( 'v1' === $pair[0] ) {
				$signatures[] = $pair[1];
			}
		}

		if ( '' === $timestamp || empty( $signatures ) ) {
			return false;
		}

		if ( abs( time() - (int) $timestamp ) > $tolerance_seconds ) {
			Logger::error( 'Stripe webhook signature rejected: timestamp outside tolerance.' );
			return false;
		}

		$expected = hash_hmac( 'sha256', $timestamp . '.' . $payload, $secret );

		foreach ( $signatures as $signature ) {
			if ( hash_equals( $expected, $signature ) ) {
				return true;
			}
		}

		Logger::error( 'Stripe webhook signature mismatch.' );
		return false;
	}
}
