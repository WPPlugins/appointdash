<?php
/**
 * Theme color helpers — one brand color drives accents/gradients.
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Support;

use AmtekBooking\Database\Repositories\SettingsRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ThemeColor {

	public const DEFAULT = '#1e3a8a';

	public const DEFAULT_SIDEBAR_BG = '#0ea5e9';

	public const DEFAULT_BANNER_BG = '#0284c7';

	/** Admin menu / brand / icon text defaults (readable on the sky sidebar). */
	public const DEFAULT_SIDEBAR_TEXT = '#000000';

	public const DEFAULT_SIDEBAR_BRAND_TEXT = '#000000';

	public const DEFAULT_SIDEBAR_ICON = '#000000';

	/**
	 * Normalize a hex color or fall back to $fallback.
	 */
	public static function normalize( ?string $hex, string $fallback = self::DEFAULT ): string {
		$hex = strtolower( trim( (string) $hex ) );
		if ( preg_match( '/^#([a-f0-9]{3})$/', $hex, $m ) ) {
			$h   = $m[1];
			$hex = '#' . $h[0] . $h[0] . $h[1] . $h[1] . $h[2] . $h[2];
		}
		if ( preg_match( '/^#[a-f0-9]{6}$/', $hex ) ) {
			return $hex;
		}

		$fallback = strtolower( trim( $fallback ) );
		if ( preg_match( '/^#([a-f0-9]{3})$/', $fallback, $m ) ) {
			$h        = $m[1];
			$fallback = '#' . $h[0] . $h[0] . $h[1] . $h[1] . $h[2] . $h[2];
		}

		return preg_match( '/^#[a-f0-9]{6}$/', $fallback ) ? $fallback : self::DEFAULT;
	}

	/**
	 * Current saved theme color (default navy).
	 */
	public static function current(): string {
		$settings = new SettingsRepository();
		return self::normalize( (string) $settings->get( 'theme_color', self::DEFAULT ) );
	}

	/**
	 * Admin sidebar background.
	 */
	public static function sidebar_bg(): string {
		$settings = new SettingsRepository();
		return self::normalize(
			(string) $settings->get( 'sidebar_bg_color', self::DEFAULT_SIDEBAR_BG ),
			self::DEFAULT_SIDEBAR_BG
		);
	}

	/**
	 * Admin top banner / mobile top bar background.
	 */
	public static function banner_bg(): string {
		$settings = new SettingsRepository();
		return self::normalize(
			(string) $settings->get( 'banner_bg_color', self::DEFAULT_BANNER_BG ),
			self::DEFAULT_BANNER_BG
		);
	}

	/**
	 * Side menu link text color.
	 */
	public static function sidebar_text(): string {
		$settings = new SettingsRepository();
		return self::normalize(
			(string) $settings->get( 'sidebar_text_color', self::DEFAULT_SIDEBAR_TEXT ),
			self::DEFAULT_SIDEBAR_TEXT
		);
	}

	/**
	 * Side menu brand (plugin name) text color.
	 */
	public static function sidebar_brand_text(): string {
		$settings = new SettingsRepository();
		return self::normalize(
			(string) $settings->get( 'sidebar_brand_text_color', self::DEFAULT_SIDEBAR_BRAND_TEXT ),
			self::DEFAULT_SIDEBAR_BRAND_TEXT
		);
	}

	/**
	 * Side menu / top bar icon color.
	 */
	public static function sidebar_icon(): string {
		$settings = new SettingsRepository();
		return self::normalize(
			(string) $settings->get( 'sidebar_icon_color', self::DEFAULT_SIDEBAR_ICON ),
			self::DEFAULT_SIDEBAR_ICON
		);
	}

	/**
	 * @return array{r:int,g:int,b:int}
	 */
	public static function to_rgb( string $hex ): array {
		$hex = ltrim( self::normalize( $hex ), '#' );
		return array(
			'r' => hexdec( substr( $hex, 0, 2 ) ),
			'g' => hexdec( substr( $hex, 2, 2 ) ),
			'b' => hexdec( substr( $hex, 4, 2 ) ),
		);
	}

	public static function to_hex( int $r, int $g, int $b ): string {
		return sprintf(
			'#%02x%02x%02x',
			max( 0, min( 255, $r ) ),
			max( 0, min( 255, $g ) ),
			max( 0, min( 255, $b ) )
		);
	}

	/**
	 * Adjust brightness: positive lightens, negative darkens.
	 */
	public static function adjust( string $hex, float $percent ): string {
		$rgb = self::to_rgb( $hex );
		foreach ( array( 'r', 'g', 'b' ) as $key ) {
			$val = (int) $rgb[ $key ];
			if ( $percent > 0 ) {
				$val = (int) round( $val + ( ( 255 - $val ) * ( $percent / 100 ) ) );
			} else {
				$val = (int) round( $val * ( 1 + ( $percent / 100 ) ) );
			}
			$rgb[ $key ] = $val;
		}
		return self::to_hex( $rgb['r'], $rgb['g'], $rgb['b'] );
	}

	/**
	 * Mix two hex colors (0 = a, 100 = b).
	 */
	public static function mix( string $a, string $b, float $percent ): string {
		$a_rgb = self::to_rgb( $a );
		$b_rgb = self::to_rgb( $b );
		$p     = max( 0.0, min( 100.0, $percent ) ) / 100;
		return self::to_hex(
			(int) round( $a_rgb['r'] + ( ( $b_rgb['r'] - $a_rgb['r'] ) * $p ) ),
			(int) round( $a_rgb['g'] + ( ( $b_rgb['g'] - $a_rgb['g'] ) * $p ) ),
			(int) round( $a_rgb['b'] + ( ( $b_rgb['b'] - $a_rgb['b'] ) * $p ) )
		);
	}

	/**
	 * Full palette derived from one brand color.
	 *
	 * @return array<string,string>
	 */
	public static function palette( ?string $hex = null ): array {
		$primary = self::normalize( $hex ?? self::current() );
		$rgb     = self::to_rgb( $primary );

		return array(
			'primary'         => $primary,
			'primary_hover'   => self::adjust( $primary, 12 ),
			'primary_deep'    => self::adjust( $primary, -18 ),
			'primary_soft'    => sprintf( 'rgba(%d, %d, %d, 0.10)', $rgb['r'], $rgb['g'], $rgb['b'] ),
			'primary_light'   => sprintf( 'rgba(%d, %d, %d, 0.08)', $rgb['r'], $rgb['g'], $rgb['b'] ),
			'primary_ring'    => sprintf( 'rgba(%d, %d, %d, 0.22)', $rgb['r'], $rgb['g'], $rgb['b'] ),
			'primary_tint'    => self::mix( $primary, '#ffffff', 88 ),
			'primary_rgb'     => $rgb['r'] . ', ' . $rgb['g'] . ', ' . $rgb['b'],
			'gradient_mid'    => self::mix( $primary, '#0f172a', 45 ),
			'sidebar_accent'  => self::adjust( $primary, 35 ),
			'success_btn'     => $primary,
			'success_hover'   => self::adjust( $primary, 12 ),
		);
	}

	/**
	 * CSS custom-property block for admin + frontend.
	 */
	public static function inline_css( ?string $hex = null ): string {
		$p           = self::palette( $hex );
		$menu_text   = self::sidebar_text();
		$brand_text  = self::sidebar_brand_text();
		$icon_color  = self::sidebar_icon();
		$sidebar_bg  = self::sidebar_bg();
		// Softer companion for muted footer links — blend menu text toward the sidebar bg.
		$muted_text  = self::mix( $menu_text, $sidebar_bg, 38 );

		$rules = array(
			'--appointdash-primary'              => $p['primary'],
			'--appointdash-primary-hover'        => $p['primary_hover'],
			'--appointdash-primary-deep'         => $p['primary_deep'],
			'--appointdash-primary-soft'         => $p['primary_soft'],
			'--appointdash-primary-light'        => $p['primary_light'],
			'--appointdash-primary-ring'         => $p['primary_ring'],
			'--appointdash-primary-tint'         => $p['primary_tint'],
			'--appointdash-primary-rgb'          => $p['primary_rgb'],
			'--appointdash-gradient-mid'         => $p['gradient_mid'],
			'--appointdash-sidebar-accent'       => $p['sidebar_accent'],
			'--appointdash-sidebar-bg'           => $sidebar_bg,
			'--appointdash-topbar-bg'            => self::banner_bg(),
			'--appointdash-sidebar-text'         => $menu_text,
			'--appointdash-sidebar-brand-text'   => $brand_text,
			'--appointdash-sidebar-icon'         => $icon_color,
			'--appointdash-sidebar-muted'        => $muted_text,
			'--appointdash-success-btn'          => $p['success_btn'],
			'--appointdash-success-hover'        => $p['success_hover'],
			'--appointdash-accent'               => $p['primary'],
			'--appointdash-sage'                 => $p['primary_tint'],
		);

		$lines = array();
		foreach ( $rules as $key => $value ) {
			$lines[] = $key . ': ' . $value . ';';
		}

		$block = implode( ' ', $lines );

		return ':root, body.appointdash-fullscreen, .appointdash-admin-wrap, .appointdash-widget, .appointdash-portal { ' . $block . ' }';
	}
}
