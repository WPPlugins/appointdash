<?php
/**
 * Admin template renderer.
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Loads PHP templates with extracted variables.
 */
final class View {

	/**
	 * @param array<string,mixed> $vars Variables for the template.
	 */
	public static function render( string $template, array $vars = array() ): void {
		$file = APPOINTDASH_TEMPLATES_DIR . 'admin/' . $template . '.php';

		if ( ! is_readable( $file ) ) {
			// A partial belonging to an uninstalled module must not break the screen.
			if ( 0 === strpos( $template, 'partials/' ) ) {
				return;
			}
			echo '<div class="wrap"><p>' . esc_html__( 'Template not found.', 'appointdash' ) . '</p></div>';
			return;
		}

		// phpcs:ignore WordPress.PHP.DontExtract.extract_extract
		extract( $vars, EXTR_SKIP );
		include $file;
	}

	/**
	 * @param array<string,mixed> $vars Variables for the partial.
	 */
	public static function partial( string $name, array $vars = array() ): void {
		self::render( 'partials/' . $name, $vars );
	}
}
