<?php
/**
 * Plugin-owned secret key material.
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Support;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Random secret that belongs to this plugin only.
 *
 * Signed links and stored-credential encryption use this value. They never
 * use WordPress authentication keys, salts, or cookies.
 *
 * A site owner may define APPOINTDASH_SECRET_KEY in wp-config.php to keep the
 * secret out of the database. Otherwise a random value is generated once and
 * stored in a non-autoloaded option.
 */
final class Secret {

	public const OPTION = 'appointdash_secret_key';

	/**
	 * Raw secret string. Never empty.
	 */
	public static function get(): string {
		if ( defined( 'APPOINTDASH_SECRET_KEY' ) && is_string( APPOINTDASH_SECRET_KEY ) && '' !== APPOINTDASH_SECRET_KEY ) {
			return APPOINTDASH_SECRET_KEY;
		}

		$stored = get_option( self::OPTION, '' );
		if ( is_string( $stored ) && strlen( $stored ) >= 64 ) {
			return $stored;
		}

		$generated = bin2hex( random_bytes( 32 ) );

		// add_option() fails if another request created the secret first; read theirs.
		if ( ! add_option( self::OPTION, $generated, '', false ) ) {
			$stored = get_option( self::OPTION, '' );
			if ( is_string( $stored ) && strlen( $stored ) >= 64 ) {
				return $stored;
			}
			update_option( self::OPTION, $generated, false );
		}

		return $generated;
	}

	/**
	 * Keyed HMAC-SHA256 for one purpose, so signatures for different uses never match.
	 */
	public static function sign( string $purpose, string $data ): string {
		return hash_hmac( 'sha256', $purpose . '|' . $data, self::get() );
	}
}
