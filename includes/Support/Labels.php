<?php
/**
 * Configurable UI labels (Location / Service / Staff → custom names).
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Support;

use AmtekBooking\Database\Repositories\SettingsRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lets a business rename core nouns without changing database keys or REST routes.
 */
final class Labels {

	/**
	 * @var array<string, array{singular:string,plural:string}>
	 */
	public const DEFAULTS = array(
		'location' => array(
			'singular' => 'Location',
			'plural'   => 'Locations',
		),
		'service'  => array(
			'singular' => 'Service',
			'plural'   => 'Services',
		),
		'staff'    => array(
			'singular' => 'Staff',
			'plural'   => 'Staff',
		),
	);

	/** @deprecated Use DEFAULTS['staff']['singular']. */
	public const DEFAULT_STAFF_SINGULAR = 'Staff';

	/** @deprecated Use DEFAULTS['staff']['plural']. */
	public const DEFAULT_STAFF_PLURAL = 'Staff';

	/** @var array<string, array{singular:string,plural:string}>|null */
	private static ?array $cache = null;

	/**
	 * @return string[]
	 */
	public static function keys(): array {
		return array_keys( self::DEFAULTS );
	}

	/**
	 * @return array<string, array{singular:string,plural:string}>
	 */
	public static function all(): array {
		if ( null !== self::$cache ) {
			return self::$cache;
		}

		$settings = new SettingsRepository();
		$out      = array();

		foreach ( self::DEFAULTS as $key => $defaults ) {
			$out[ $key ] = array(
				'singular' => self::normalize(
					(string) $settings->get( "label_{$key}_singular", $defaults['singular'] ),
					$defaults['singular']
				),
				'plural'   => self::normalize(
					(string) $settings->get( "label_{$key}_plural", $defaults['plural'] ),
					$defaults['plural']
				),
			);
		}

		self::$cache = $out;
		return self::$cache;
	}

	public static function flush(): void {
		self::$cache = null;
	}

	public static function singular( string $key ): string {
		$key = self::valid_key( $key );
		return self::all()[ $key ]['singular'];
	}

	public static function plural( string $key ): string {
		$key = self::valid_key( $key );
		return self::all()[ $key ]['plural'];
	}

	public static function singular_lower( string $key ): string {
		return self::mb_lower( self::singular( $key ) );
	}

	public static function plural_lower( string $key ): string {
		return self::mb_lower( self::plural( $key ) );
	}

	public static function staff_singular(): string {
		return self::singular( 'staff' );
	}

	public static function staff_plural(): string {
		return self::plural( 'staff' );
	}

	public static function staff_singular_lower(): string {
		return self::singular_lower( 'staff' );
	}

	public static function staff_plural_lower(): string {
		return self::plural_lower( 'staff' );
	}

	/**
	 * Build settings payload from POST for all label keys.
	 *
	 * @param array<string,mixed> $post Typically wp_unslash( $_POST ).
	 * @return array<string,string>
	 */
	public static function from_post( array $post ): array {
		$out = array();
		foreach ( self::DEFAULTS as $key => $defaults ) {
			$out[ "label_{$key}_singular" ] = self::normalize(
				Sanitizer::text( wp_unslash( (string) ( $post[ "label_{$key}_singular" ] ?? $defaults['singular'] ) ) ),
				$defaults['singular']
			);
			$out[ "label_{$key}_plural" ] = self::normalize(
				Sanitizer::text( wp_unslash( (string) ( $post[ "label_{$key}_plural" ] ?? $defaults['plural'] ) ) ),
				$defaults['plural']
			);
		}
		return $out;
	}

	/**
	 * Current values for the settings form (already normalized).
	 *
	 * @param array<string,mixed> $settings
	 * @return array<string, array{singular:string,plural:string}>
	 */
	public static function for_form( array $settings ): array {
		$out = array();
		foreach ( self::DEFAULTS as $key => $defaults ) {
			$out[ $key ] = array(
				'singular' => self::normalize(
					(string) ( $settings[ "label_{$key}_singular" ] ?? $defaults['singular'] ),
					$defaults['singular']
				),
				'plural'   => self::normalize(
					(string) ( $settings[ "label_{$key}_plural" ] ?? $defaults['plural'] ),
					$defaults['plural']
				),
			);
		}
		return $out;
	}

	/**
	 * Sanitize a posted label (plain text, modest length).
	 */
	public static function normalize( string $value, string $default ): string {
		$value = trim( wp_strip_all_tags( $value ) );
		$value = preg_replace( '/\s+/', ' ', $value ) ?? $value;
		if ( '' === $value ) {
			return $default;
		}
		if ( function_exists( 'mb_substr' ) ) {
			$value = mb_substr( $value, 0, 40 );
		} else {
			$value = substr( $value, 0, 40 );
		}
		return $value;
	}

	private static function valid_key( string $key ): string {
		$key = sanitize_key( $key );
		if ( ! isset( self::DEFAULTS[ $key ] ) ) {
			return 'staff';
		}
		return $key;
	}

	private static function mb_lower( string $value ): string {
		if ( function_exists( 'mb_strtolower' ) ) {
			return mb_strtolower( $value );
		}
		return strtolower( $value );
	}
}
