<?php
/**
 * ISO currency list for admin selects.
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Support;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Common booking currencies with display labels.
 */
final class Currencies {

	/**
	 * @return array<string,string> Code => label.
	 */
	public static function options(): array {
		return array(
			'USD' => 'USD — US Dollar',
			'EUR' => 'EUR — Euro',
			'GBP' => 'GBP — British Pound',
			'INR' => 'INR — Indian Rupee',
			'AUD' => 'AUD — Australian Dollar',
			'CAD' => 'CAD — Canadian Dollar',
			'NZD' => 'NZD — New Zealand Dollar',
			'SGD' => 'SGD — Singapore Dollar',
			'AED' => 'AED — UAE Dirham',
			'CHF' => 'CHF — Swiss Franc',
			'JPY' => 'JPY — Japanese Yen',
			'CNY' => 'CNY — Chinese Yuan',
			'ZAR' => 'ZAR — South African Rand',
			'BRL' => 'BRL — Brazilian Real',
			'MXN' => 'MXN — Mexican Peso',
		);
	}

	public static function is_valid( string $code ): bool {
		return isset( self::options()[ strtoupper( $code ) ] );
	}
}
