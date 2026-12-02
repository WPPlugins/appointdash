<?php
/**
 * Frontend template renderer.
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Frontend;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class View {

	/**
	 * @param array<string,mixed> $vars Variables for the template.
	 */
	public static function render( string $template, array $vars = array() ): void {
		$file = APPOINTDASH_TEMPLATES_DIR . 'frontend/' . $template . '.php';

		if ( ! is_readable( $file ) ) {
			echo '<p>' . esc_html__( 'Template not found.', 'appointdash' ) . '</p>';
			return;
		}

		// phpcs:ignore WordPress.PHP.DontExtract.extract_extract
		extract( $vars, EXTR_SKIP );
		include $file;
	}
}
