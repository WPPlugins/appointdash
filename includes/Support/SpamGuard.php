<?php
/**
 * Public-form spam protection (honeypot, rate limits, optional CAPTCHA hook).
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Support;

use AmtekBooking\Database\Repositories\SettingsRepository;
use WP_REST_Request;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound

/**
 * Shared checks for booking-widget and customer auth endpoints.
 */
final class SpamGuard {

	/**
	 * Honeypot field name — must be empty. Bots that autofill every input trip this.
	 */
	public const HONEYPOT_FIELD = 'appointdash_company_url';

	/**
	 * Client-rendered form load timestamp (unix seconds).
	 */
	public const TIMESTAMP_FIELD = 'appointdash_form_ts';

	/**
	 * Minimum seconds between form render and submit (timing trap).
	 */
	private const MIN_FILL_SECONDS = 2;

	/**
	 * Maximum form age before the timestamp is treated as stale / replayed.
	 */
	private const MAX_FILL_SECONDS = 86400;

	/**
	 * @param string               $action  Logical action key (register, login, booking, checkout…).
	 * @param WP_REST_Request|null $request Incoming REST request when available.
	 * @return true|\WP_Error
	 */
	public static function assert_allowed( string $action, ?WP_REST_Request $request = null ) {
		$params = $request ? $request->get_params() : array();

		$honeypot = self::honeypot_value( $params );
		if ( '' !== $honeypot ) {
			return new \WP_Error(
				'appointdash_spam_honeypot',
				__( 'Unable to process this request.', 'appointdash' ),
				array( 'status' => 422 )
			);
		}

		$timing = self::check_timing( $params );
		if ( is_wp_error( $timing ) ) {
			return $timing;
		}

		/**
		 * Optional CAPTCHA / bot challenge. Return a WP_Error to block the request.
		 *
		 * @param true|\WP_Error       $result  Pass-through result.
		 * @param string               $action  Action key.
		 * @param WP_REST_Request|null $request REST request or null.
		 */
		$captcha = apply_filters( 'appointdash_spam_captcha_check', true, $action, $request );
		if ( is_wp_error( $captcha ) ) {
			return $captcha;
		}

		$rate = self::check_rate_limit( $action );
		if ( is_wp_error( $rate ) ) {
			return $rate;
		}

		return true;
	}

	/**
	 * Record a successful or attempted submission against the rate-limit bucket.
	 * Call after assert_allowed() so blocked honeypots do not burn the budget.
	 */
	public static function hit( string $action ): void {
		if ( ! self::rate_limiting_enabled() ) {
			return;
		}

		$key     = self::rate_key( $action );
		$current = (int) get_transient( $key );
		$limits  = self::limits_for( $action );
		set_transient( $key, $current + 1, $limits['window'] );
	}

	/**
	 * @param array<string,mixed> $params Request params.
	 */
	private static function honeypot_value( array $params ): string {
		if ( ! self::honeypot_enabled() ) {
			return '';
		}

		$value = $params[ self::HONEYPOT_FIELD ] ?? '';
		return is_string( $value ) ? trim( $value ) : '';
	}

	/**
	 * @param array<string,mixed> $params Request params.
	 * @return true|\WP_Error
	 */
	private static function check_timing( array $params ) {
		if ( ! self::honeypot_enabled() ) {
			return true;
		}

		$raw = $params[ self::TIMESTAMP_FIELD ] ?? null;
		if ( null === $raw || '' === $raw ) {
			// Older clients / non-widget callers — skip rather than hard-fail.
			return true;
		}

		$ts = (int) $raw;
		if ( $ts <= 0 ) {
			return true;
		}

		$age = time() - $ts;
		if ( $age < self::MIN_FILL_SECONDS ) {
			return new \WP_Error(
				'appointdash_spam_too_fast',
				__( 'Please wait a moment and try again.', 'appointdash' ),
				array( 'status' => 429 )
			);
		}

		if ( $age > self::MAX_FILL_SECONDS ) {
			return new \WP_Error(
				'appointdash_spam_stale',
				__( 'This form expired. Please reload the page and try again.', 'appointdash' ),
				array( 'status' => 422 )
			);
		}

		return true;
	}

	/**
	 * @return true|\WP_Error
	 */
	private static function check_rate_limit( string $action ) {
		if ( ! self::rate_limiting_enabled() ) {
			return true;
		}

		$key     = self::rate_key( $action );
		$current = (int) get_transient( $key );
		$limits  = self::limits_for( $action );

		if ( $current >= $limits['max'] ) {
			return new \WP_Error(
				'appointdash_spam_rate_limit',
				__( 'Too many attempts. Please wait a few minutes and try again.', 'appointdash' ),
				array( 'status' => 429 )
			);
		}

		return true;
	}

	/**
	 * @return array{max:int,window:int}
	 */
	private static function limits_for( string $action ): array {
		$defaults = array(
			'register'  => array( 'max' => 5, 'window' => HOUR_IN_SECONDS ),
			'login'     => array( 'max' => 12, 'window' => 15 * MINUTE_IN_SECONDS ),
			'booking'   => array( 'max' => 20, 'window' => HOUR_IN_SECONDS ),
			'checkout'  => array( 'max' => 15, 'window' => HOUR_IN_SECONDS ),
			'reschedule'=> array( 'max' => 15, 'window' => HOUR_IN_SECONDS ),
			'upload'    => array( 'max' => 40, 'window' => HOUR_IN_SECONDS ),
			'default'   => array( 'max' => 30, 'window' => HOUR_IN_SECONDS ),
		);

		$chosen = $defaults[ $action ] ?? $defaults['default'];

		/**
		 * @param array{max:int,window:int} $chosen Limits for this action.
		 * @param string                    $action Action key.
		 */
		return apply_filters( 'appointdash_spam_rate_limits', $chosen, $action );
	}

	private static function rate_key( string $action ): string {
		$ip = self::client_ip();
		$uid = get_current_user_id();
		$who = $uid > 0 ? 'u' . $uid : 'ip' . md5( $ip );
		return 'appointdash_spam_' . sanitize_key( $action ) . '_' . $who;
	}

	private static function client_ip(): string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] )
			? sanitize_text_field( wp_unslash( (string) $_SERVER['REMOTE_ADDR'] ) )
			: '';
		return '' !== $ip ? $ip : 'unknown';
	}

	private static function honeypot_enabled(): bool {
		return ! empty( ( new SettingsRepository() )->get( 'spam_honeypot_enabled', 1 ) );
	}

	private static function rate_limiting_enabled(): bool {
		return ! empty( ( new SettingsRepository() )->get( 'spam_rate_limit_enabled', 1 ) );
	}
}
