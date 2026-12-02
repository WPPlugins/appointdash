<?php
/**
 * Validation helpers.
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Support;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shared validation rules for admin forms.
 */
final class Validator {

	/**
	 * @return string[] Error messages.
	 */
	public static function required_string( string $value, string $field_label ): array {
		if ( '' === trim( $value ) ) {
			return array(
				sprintf(
					/* translators: %s: field label */
					__( '%s is required.', 'appointdash' ),
					$field_label
				),
			);
		}
		return array();
	}

	/**
	 * @return string[] Error messages.
	 */
	public static function email( string $value, string $field_label, bool $required = false ): array {
		if ( '' === $value ) {
			return $required ? self::required_string( $value, $field_label ) : array();
		}
		if ( ! is_email( $value ) ) {
			return array(
				sprintf(
					/* translators: %s: field label */
					__( '%s must be a valid email address.', 'appointdash' ),
					$field_label
				),
			);
		}
		return array();
	}

	/**
	 * @return string[] Error messages.
	 */
	public static function positive_minutes( int $value, string $field_label ): array {
		if ( $value <= 0 ) {
			return array(
				sprintf(
					/* translators: %s: field label */
					__( '%s must be greater than zero.', 'appointdash' ),
					$field_label
				),
			);
		}
		return array();
	}

	/**
	 * @return string[] Error messages.
	 */
	public static function non_negative_minutes( int $value, string $field_label ): array {
		if ( $value < 0 ) {
			return array(
				sprintf(
					/* translators: %s: field label */
					__( '%s cannot be negative.', 'appointdash' ),
					$field_label
				),
			);
		}
		return array();
	}

	/**
	 * @return string[] Error messages.
	 */
	public static function timezone( string $value ): array {
		if ( '' === $value ) {
			return array( __( 'Timezone is required.', 'appointdash' ) );
		}
		if ( ! Timezone::is_valid( $value ) ) {
			return array( __( 'Invalid timezone selected.', 'appointdash' ) );
		}
		return array();
	}

	/**
	 * @return string[] Error messages.
	 */
	public static function currency( string $value ): array {
		if ( ! preg_match( '/^[A-Z]{3}$/', $value ) ) {
			return array( __( 'Currency must be a 3-letter ISO code.', 'appointdash' ) );
		}
		return array();
	}

	/**
	 * @return string[] Error messages.
	 */
	public static function time_range( string $start, string $end ): array {
		if ( $start >= $end ) {
			return array( __( 'End time must be after start time.', 'appointdash' ) );
		}
		return array();
	}

	/**
	 * @return string[] Error messages.
	 */
	public static function date_range( string $start, string $end ): array {
		if ( $start > $end ) {
			return array( __( 'End date must be on or after start date.', 'appointdash' ) );
		}
		return array();
	}

	/**
	 * @return string[] Error messages.
	 */
	public static function datetime_range( string $start_utc, string $end_utc ): array {
		try {
			$start = new \DateTimeImmutable( $start_utc, new \DateTimeZone( 'UTC' ) );
			$end   = new \DateTimeImmutable( $end_utc, new \DateTimeZone( 'UTC' ) );
		} catch ( \Exception $e ) {
			return array( __( 'Invalid date/time range.', 'appointdash' ) );
		}
		if ( $start >= $end ) {
			return array( __( 'End date/time must be after start date/time.', 'appointdash' ) );
		}
		return array();
	}
}
