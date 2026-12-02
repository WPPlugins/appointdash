<?php
/**
 * Settings option access.
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Database\Repositories;

use AmtekBooking\Core\Installer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads and writes the appointdash_settings option.
 */
final class SettingsRepository {

	private const OPTION = 'appointdash_settings';

	/**
	 * @return array<string,mixed>
	 */
	public function all(): array {
		$settings = get_option( self::OPTION, array() );
		if ( ! is_array( $settings ) ) {
			$settings = array();
		}
		return array_merge( Installer::default_settings(), $settings );
	}

	/**
	 * @param array<string,mixed> $settings Partial or full settings.
	 */
	public function save( array $settings ): bool {
		$merged = array_merge( $this->all(), $settings );
		return update_option( self::OPTION, $merged );
	}

	public function get( string $key, mixed $default = null ): mixed {
		$all = $this->all();
		return $all[ $key ] ?? $default;
	}
}

