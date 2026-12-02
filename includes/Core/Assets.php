<?php
/**
 * Admin asset loader.
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Core;

use AmtekBooking\Database\Repositories\SettingsRepository;
use AmtekBooking\Support\ThemeColor;
use AmtekBooking\Support\WidgetAppearance;
use AmtekBooking\Rest\RestServiceProvider;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Enqueues CSS/JS only on plugin admin screens.
 */
final class Assets {

	public function register(): void {
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin' ) );
	}

	public function enqueue_admin( string $hook_suffix ): void {
		if ( ! $this->is_plugin_screen( $hook_suffix ) ) {
			return;
		}

		wp_enqueue_media();

		wp_enqueue_style(
			'appointdash-admin',
			APPOINTDASH_ASSETS_URL . 'admin/css/admin.css',
			array(),
			APPOINTDASH_VERSION
		);
		wp_add_inline_style( 'appointdash-admin', ThemeColor::inline_css() );


		wp_enqueue_script(
			'appointdash-admin',
			APPOINTDASH_ASSETS_URL . 'admin/js/admin.js',
			array( 'jquery' ),
			APPOINTDASH_VERSION,
			true
		);

		wp_localize_script(
			'appointdash-admin',
			'appointdashAdmin',
			array(
				'mediaTitle'   => __( 'Select photo', 'appointdash' ),
				'mediaButton'  => __( 'Use this image', 'appointdash' ),
				'restUrl'      => esc_url_raw( rest_url( RestServiceProvider::NAMESPACE ) ),
				'restNonce'    => wp_create_nonce( 'wp_rest' ),
				'themeDefault' => ThemeColor::DEFAULT,
				'stepLabels'   => WidgetAppearance::step_labels(),
				'i18n'         => array(
					'selectStaffServiceDate' => __( 'Select staff, service, and date to load available times.', 'appointdash' ),
					'loadingTimes'           => __( 'Loading available times…', 'appointdash' ),
					'noSlots'                => __( 'No available times for this date.', 'appointdash' ),
					'slotsError'             => __( 'Could not load available times.', 'appointdash' ),
					'removeTime'             => __( 'Remove this time', 'appointdash' ),
					'moveUp'                 => __( 'Move up', 'appointdash' ),
					'moveDown'               => __( 'Move down', 'appointdash' ),
				),
			)
		);

	}


	private function is_plugin_screen( string $hook_suffix ): bool {
		return str_contains( $hook_suffix, '_page_appointdash-' )
			|| str_contains( $hook_suffix, '_page_appointdash' )
			|| 'toplevel_page_appointdash' === $hook_suffix;
	}
}
