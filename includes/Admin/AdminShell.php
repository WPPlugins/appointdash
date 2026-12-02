<?php
/**
 * Fullscreen admin app shell (sidebar + mobile top bar).
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders a dedicated fullscreen layout on AppointDash admin screens.
 */
final class AdminShell {

	public function register(): void {
		add_filter( 'admin_body_class', array( $this, 'body_class' ) );
		add_action( 'in_admin_header', array( $this, 'render' ), 0 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_early_styles' ), 1 );
	}

	/**
	 * @param string $classes Space-separated body classes.
	 */
	public function body_class( string $classes ): string {
		if ( ! $this->is_plugin_screen() ) {
			return $classes;
		}

		return $classes . ' appointdash-fullscreen';
	}

	public function render(): void {
		if ( ! $this->is_plugin_screen() ) {
			return;
		}

		View::partial(
			'app-shell',
			array(
				'items'             => AdminNav::items(),
				'current_page'      => AdminNav::current_page(),
				'wp_url'            => admin_url(),
				'show_sign_out'     => self::show_sign_out(),
				'sign_out_url'      => wp_logout_url( home_url( '/' ) ),
				'show_back_to_wp'   => current_user_can( 'manage_options' ),
			)
		);
	}

	/**
	 * Managers and Agents use the app as their home — offer Sign out in the shell.
	 */
	private static function show_sign_out(): bool {
		if ( ! is_user_logged_in() || current_user_can( 'manage_options' ) ) {
			return false;
		}

		$user  = wp_get_current_user();
		$roles = (array) $user->roles;

		return in_array( \AmtekBooking\Core\Capabilities::STAFF_ROLE, $roles, true )
			|| in_array( \AmtekBooking\Core\Capabilities::MANAGER_ROLE, $roles, true )
			|| current_user_can( 'appointdash_view_own_bookings' )
			|| current_user_can( 'appointdash_manage_bookings' );
	}

	/**
	 * Critical CSS so the WP chrome is hidden before paint (avoids flash).
	 */
	public function enqueue_early_styles(): void {
		if ( ! $this->is_plugin_screen() ) {
			return;
		}

		$css = 'html.wp-toolbar{padding-top:0!important}'
			. 'body.appointdash-fullscreen #wpadminbar,body.appointdash-fullscreen #adminmenuback,body.appointdash-fullscreen #adminmenuwrap,body.appointdash-fullscreen #adminmenumain,body.appointdash-fullscreen #wpfooter,body.appointdash-fullscreen #screen-meta,body.appointdash-fullscreen #screen-meta-links{display:none!important}'
			. 'body.appointdash-fullscreen #wpcontent,body.appointdash-fullscreen #wpbody,body.appointdash-fullscreen #wpbody-content{margin-left:0!important;padding-left:0!important;padding-right:0!important}'
			. 'body.appointdash-fullscreen #wpcontent{margin-left:260px!important;max-width:none!important}'
			. 'body.appointdash-fullscreen #wpwrap,body.appointdash-fullscreen #wpbody,body.appointdash-fullscreen #wpbody-content{overflow-x:hidden}'
			. '@media screen and (max-width:782px){body.appointdash-fullscreen #wpcontent{margin-left:0!important}}';

		wp_register_style( 'appointdash-fullscreen-critical', false, array(), APPOINTDASH_VERSION );
		wp_enqueue_style( 'appointdash-fullscreen-critical' );
		wp_add_inline_style( 'appointdash-fullscreen-critical', $css );
	}

	private function is_plugin_screen(): bool {
		return '' !== AdminNav::current_page();
	}
}
