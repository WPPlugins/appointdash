<?php
/**
 * Timezone helpers (labels + UTC offsets).
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Support;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Formats and lists PHP timezones with human-readable UTC offsets.
 */
final class Timezone {

	/**
	 * @return array<int,array{value:string,label:string,offset:string,offset_seconds:int}>
	 */
	public static function choices( ?int $at_timestamp = null ): array {
		$at      = $at_timestamp ?? time();
		$choices = array();

		foreach ( timezone_identifiers_list() as $id ) {
			$meta = self::meta( $id, $at );
			if ( null === $meta ) {
				continue;
			}
			$choices[] = $meta;
		}

		usort(
			$choices,
			static function ( array $a, array $b ): int {
				if ( $a['offset_seconds'] === $b['offset_seconds'] ) {
					return strcasecmp( $a['value'], $b['value'] );
				}
				return $a['offset_seconds'] <=> $b['offset_seconds'];
			}
		);

		return $choices;
	}

	/**
	 * @return array{value:string,label:string,offset:string,offset_seconds:int}|null
	 */
	public static function meta( string $timezone, ?int $at_timestamp = null ): ?array {
		$timezone = trim( $timezone );
		if ( '' === $timezone || ! self::is_valid( $timezone ) ) {
			return null;
		}

		$at = $at_timestamp ?? time();
		try {
			$tz      = new \DateTimeZone( $timezone );
			$offset  = $tz->getOffset( new \DateTimeImmutable( '@' . $at ) );
			$formatted = self::format_offset( $offset );
		} catch ( \Exception $e ) {
			return null;
		}

		return array(
			'value'          => $timezone,
			'offset'         => $formatted,
			'offset_seconds' => $offset,
			'label'          => sprintf( '(%s) %s', $formatted, $timezone ),
		);
	}

	public static function label( string $timezone, ?int $at_timestamp = null ): string {
		$meta = self::meta( $timezone, $at_timestamp );
		return $meta ? $meta['label'] : $timezone;
	}

	public static function is_valid( string $timezone ): bool {
		if ( '' === $timezone ) {
			return false;
		}
		try {
			new \DateTimeZone( $timezone );
			return true;
		} catch ( \Exception $e ) {
			return false;
		}
	}

	/**
	 * Normalize a submitted timezone, falling back when empty/invalid.
	 */
	public static function sanitize( string $timezone, string $fallback = 'UTC' ): string {
		$timezone = trim( $timezone );
		if ( self::is_valid( $timezone ) ) {
			return $timezone;
		}
		if ( self::is_valid( $fallback ) ) {
			return $fallback;
		}
		return 'UTC';
	}

	/**
	 * Format seconds east of UTC as UTC±HH:MM (e.g. UTC+05:30, UTC-05:00).
	 */
	public static function format_offset( int $offset_seconds ): string {
		$sign    = $offset_seconds < 0 ? '-' : '+';
		$abs     = abs( $offset_seconds );
		$hours   = (int) floor( $abs / 3600 );
		$minutes = (int) floor( ( $abs % 3600 ) / 60 );

		return sprintf( 'UTC%s%02d:%02d', $sign, $hours, $minutes );
	}
}
