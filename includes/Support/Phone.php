<?php
/**
 * Phone number normalisation.
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Support;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Customer phone numbers are collected as free text ("(555) 123-4567", "555.123.4567"),
 * but carriers only accept E.164 (`+15551234567`). This turns the former into the latter,
 * falling back to the site's default dialling code when the number has no country prefix.
 *
 * It deliberately does not validate that the number exists — the carrier does that, and a
 * rejected send is logged rather than blocking the booking.
 */
final class Phone {

	/**
	 * Convert a stored phone number to E.164, or return '' when it cannot be.
	 *
	 * @param string $raw          Number as the customer typed it.
	 * @param string $country_code Default dialling code, with or without "+" (e.g. "1", "+44").
	 */
	public static function to_e164( string $raw, string $country_code = '' ): string {
		$raw = trim( $raw );

		if ( '' === $raw ) {
			return '';
		}

		// "00" is the international prefix in much of the world; E.164 wants "+".
		if ( str_starts_with( $raw, '00' ) ) {
			$raw = '+' . substr( $raw, 2 );
		}

		$has_plus = str_starts_with( $raw, '+' );
		$digits   = preg_replace( '/\D+/', '', $raw );

		if ( ! is_string( $digits ) || '' === $digits ) {
			return '';
		}

		if ( $has_plus ) {
			return self::plausible( $digits ) ? '+' . $digits : '';
		}

		$prefix = preg_replace( '/\D+/', '', $country_code );
		$prefix = is_string( $prefix ) ? $prefix : '';

		if ( '' === $prefix ) {
			// No default code configured: only a number that already carries one is usable.
			return '';
		}

		// A leading zero is a national trunk prefix (UK "07911…", DE "0151…"); E.164
		// drops it and puts the country code in its place.
		if ( str_starts_with( $digits, '0' ) ) {
			$digits = ltrim( $digits, '0' );

			return self::plausible( $prefix . $digits ) ? '+' . $prefix . $digits : '';
		}

		// Without a "+" there is no certain way to tell "1 555 123 4567" (already
		// international) from a national number that happens to open with the same
		// digits, so treat it as already-prefixed only when it is long enough to be a
		// full international number — country code plus a 9-digit-or-longer subscriber
		// number. Anything shorter is a national number and gets the code prepended.
		// Admins who need certainty should store numbers with a leading "+".
		$already_international = str_starts_with( $digits, $prefix )
			&& strlen( $digits ) >= ( strlen( $prefix ) + 9 );

		if ( ! $already_international ) {
			$digits = $prefix . $digits;
		}

		return self::plausible( $digits ) ? '+' . $digits : '';
	}

	/**
	 * Normalise the default dialling code for storage: digits only, no "+".
	 */
	public static function normalize_country_code( string $value ): string {
		$digits = preg_replace( '/\D+/', '', trim( $value ) );

		return is_string( $digits ) ? substr( $digits, 0, 4 ) : '';
	}

	/**
	 * E.164 allows at most 15 digits; anything under 7 is not a dialable number.
	 */
	private static function plausible( string $digits ): bool {
		$length = strlen( $digits );

		return $length >= 7 && $length <= 15;
	}
}
