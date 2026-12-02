<?php
/**
 * Input sanitization helpers.
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Support;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Boundary sanitizers for admin and REST input.
 */
final class Sanitizer {

	public static function text( mixed $value ): string {
		return sanitize_text_field( (string) $value );
	}

	public static function textarea( mixed $value ): string {
		return sanitize_textarea_field( (string) $value );
	}

	public static function email( mixed $value ): string {
		return sanitize_email( (string) $value );
	}

	public static function slug( mixed $value ): string {
		return sanitize_title( (string) $value );
	}

	public static function positive_int( mixed $value, int $default = 0 ): int {
		$int = absint( $value );
		return $int > 0 ? $int : $default;
	}

	public static function non_negative_int( mixed $value, int $default = 0 ): int {
		return max( 0, absint( $value ) );
	}

	public static function status( mixed $value, array $allowed, string $default ): string {
		$value = self::text( $value );
		return in_array( $value, $allowed, true ) ? $value : $default;
	}

	public static function time( mixed $value ): string {
		$value = self::text( $value );
		if ( preg_match( '/^\d{2}:\d{2}(:\d{2})?$/', $value ) ) {
			return strlen( $value ) === 5 ? $value . ':00' : $value;
		}
		return '00:00:00';
	}

	public static function decimal( mixed $value ): ?string {
		if ( '' === $value || null === $value ) {
			return null;
		}
		return number_format( (float) $value, 2, '.', '' );
	}

	/**
	 * @param mixed $value Raw checkbox value.
	 */
	public static function bool( mixed $value ): bool {
		return ! empty( $value );
	}

	/**
	 * @param mixed $value Raw ID list.
	 * @return int[]
	 */
	public static function id_list( mixed $value ): array {
		if ( ! is_array( $value ) ) {
			return array();
		}
		return array_values( array_unique( array_filter( array_map( 'absint', $value ) ) ) );
	}
}
