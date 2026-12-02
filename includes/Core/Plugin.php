<?php
/**
 * Main plugin orchestrator.
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound

/**
 * Bootstraps and wires together the plugin's services.
 */
final class Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var Plugin|null
	 */
	private static ?Plugin $instance = null;

	/**
	 * Whether boot() has already run.
	 *
	 * @var bool
	 */
	private bool $booted = false;

	/**
	 * Private constructor; use instance().
	 */
	private function __construct() {}

	/**
	 * Retrieve the shared instance.
	 */
	public static function instance(): Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Boot the plugin. Safe to call once per request.
	 */
	public function boot(): void {
		if ( $this->booted ) {
			return;
		}

		$this->booted = true;

		$this->load_textdomain();
		\AmtekBooking\Support\LegacyPrefix::migrate();
		\AmtekBooking\Support\LegacyPrefix::register_bridges();
		Installer::ensure_schema();
		$this->maybe_upgrade_database();
		$this->register_services();

		/**
		 * Fires once the plugin has finished booting.
		 *
		 * @param Plugin $plugin The plugin instance.
		 */
		do_action( 'appointdash_booted', $this );
	}

	/**
	 * Translations for WordPress.org are loaded automatically since WP 4.6.
	 * Kept as a no-op hook point for non-.org installs / older WP if needed later.
	 */
	private function load_textdomain(): void {
		// Intentionally empty — wordpress.org loads appointdash translations automatically.
	}

	/**
	 * Run schema upgrades in the admin when the DB version is out of date.
	 */
	private function maybe_upgrade_database(): void {
		add_action(
			'admin_init',
			static function (): void {
				Installer::maybe_upgrade();
			}
		);
	}

	/**
	 * Register the plugin's runtime services.
	 */
	private function register_services(): void {

		$this->configure_customer_front_end();
		Capabilities::register();

		( new \AmtekBooking\Rest\RestServiceProvider() )->register();
		( new \AmtekBooking\Frontend\FrontendAssets() )->register();
		( new \AmtekBooking\Frontend\Shortcodes() )->register();
		( new \AmtekBooking\Frontend\PaymentReturnController() )->register();
		( new Cron() )->register();

		( new \AmtekBooking\Domain\Notification\ChannelDispatcher() )->register();
		( new \AmtekBooking\Domain\Activity\ActivityLogger() )->register();

		if ( is_admin() ) {
			( new Assets() )->register();
			( new \AmtekBooking\Admin\AdminMenu() )->register();
			( new \AmtekBooking\Admin\AdminShell() )->register();
		}


		/**
		 * Allow add-ons to hook into service registration.
		 *
		 * @param Plugin $plugin The plugin instance.
		 */
		do_action( 'appointdash_register_services', $this );
	}

	/**
	 * Keep portal customers on the front end (no wp-admin, no toolbar).
	 *
	 * Agents / Managers always go to AppointDash admin after login. On shops with
	 * WooCommerce, WC also locks non-editors out of wp-admin → /my-account/; we
	 * must allow AppointDash roles through that gate.
	 */
	private function configure_customer_front_end(): void {
		add_filter(
			'show_admin_bar',
			static function ( $show ) {
				if ( ! is_user_logged_in() ) {
					return $show;
				}

				return self::should_lock_to_front_end( wp_get_current_user() ) ? false : $show;
			}
		);

		$login_redirect = static function ( $redirect_to, $requested_redirect_to = '', $user = null ) {
			// woocommerce_login_redirect passes ( $redirect, $user ) only.
			if ( $requested_redirect_to instanceof \WP_User || is_wp_error( $requested_redirect_to ) ) {
				$user                  = $requested_redirect_to;
				$requested_redirect_to = '';
			}

			if ( ! ( $user instanceof \WP_User ) || is_wp_error( $user ) || (int) $user->ID <= 0 ) {
				return $redirect_to;
			}

			$user = new \WP_User( (int) $user->ID );

			// Full WP administrators stay on the WordPress dashboard.
			if ( user_can( $user, 'manage_options' ) ) {
				return $redirect_to;
			}

			if ( self::can_access_plugin_admin( $user ) ) {
				$requested = is_string( $requested_redirect_to ) ? $requested_redirect_to : '';
				$target    = is_string( $redirect_to ) ? $redirect_to : '';

				if ( '' !== $requested && self::is_admin_url( $requested ) && ! self::is_wp_profile_or_admin_root( $requested ) ) {
					return $requested;
				}
				if ( '' !== $target && self::is_admin_url( $target ) && ! self::is_wp_profile_or_admin_root( $target ) ) {
					return $target;
				}

				return admin_url( 'admin.php?page=' . \AmtekBooking\Admin\AdminMenu::MENU_SLUG );
			}

			if ( self::should_lock_to_front_end( $user ) ) {
				$requested = is_string( $requested_redirect_to ) ? $requested_redirect_to : '';
				if ( '' !== $requested && self::is_front_end_url( $requested ) ) {
					return $requested;
				}

				return home_url( '/' );
			}

			return $redirect_to;
		};

		// Late so we beat themes / WooCommerce default customer redirects.
		add_filter( 'login_redirect', $login_redirect, PHP_INT_MAX, 3 );
		add_filter( 'woocommerce_login_redirect', $login_redirect, PHP_INT_MAX, 2 );

		// WooCommerce "Restrict admin" sends anyone without edit_posts to /my-account/.
		add_filter(
			'woocommerce_prevent_admin_access',
			static function ( $prevent ) {
				if ( is_user_logged_in() && self::can_access_plugin_admin( wp_get_current_user() ) ) {
					return false;
				}
				return $prevent;
			},
			PHP_INT_MAX
		);

		add_action(
			'admin_init',
			static function (): void {
				if ( ! is_user_logged_in() ) {
					return;
				}

				$user = wp_get_current_user();
				if ( self::can_access_plugin_admin( $user ) ) {
					return;
				}

				if ( ! self::should_lock_to_front_end( $user ) ) {
					return;
				}

				// Allow admin-ajax / admin-post so front-end flows still work.
				if ( wp_doing_ajax() ) {
					return;
				}

				if ( isset( $GLOBALS['pagenow'] ) && in_array( (string) $GLOBALS['pagenow'], array( 'admin-ajax.php', 'admin-post.php' ), true ) ) {
					return;
				}

				wp_safe_redirect( home_url( '/' ) );
				exit;
			},
			0
		);
	}

	/**
	 * Whether this login should be kept off wp-admin (portal customer).
	 */
	private static function should_lock_to_front_end( \WP_User $user ): bool {
		if ( (int) $user->ID <= 0 ) {
			return false;
		}

		if ( self::can_access_plugin_admin( $user ) ) {
			return false;
		}

		if ( user_can( $user, 'manage_options' ) || user_can( $user, 'edit_posts' ) ) {
			return false;
		}

		if ( '1' === (string) get_user_meta( (int) $user->ID, Capabilities::USER_META_HIDE_FROM_USERS, true ) ) {
			return true;
		}

		$roles = array_values( (array) $user->roles );

		return 1 === count( $roles ) && 'subscriber' === $roles[0];
	}

	/**
	 * AppointDash Agent / Manager (or any user with plugin admin caps).
	 */
	private static function can_access_plugin_admin( \WP_User $user ): bool {
		if ( (int) $user->ID <= 0 ) {
			return false;
		}

		$roles = array_values( (array) $user->roles );
		if ( in_array( Capabilities::STAFF_ROLE, $roles, true )
			|| in_array( Capabilities::MANAGER_ROLE, $roles, true ) ) {
			return true;
		}

		foreach ( array( 'appointdash_manage_bookings', 'appointdash_view_own_bookings', 'appointdash_manage_settings', 'appointdash_view_reports', 'appointdash_manage_own_schedule' ) as $cap ) {
			if ( user_can( $user, $cap ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether URL points at wp-admin (same site).
	 */
	private static function is_admin_url( string $url ): bool {
		$path = untrailingslashit( strtolower( (string) wp_parse_url( $url, PHP_URL_PATH ) ) );
		$admin_path = untrailingslashit( strtolower( (string) wp_parse_url( admin_url(), PHP_URL_PATH ) ) );

		if ( '' === $admin_path ) {
			return false;
		}

		return $path === $admin_path || str_starts_with( $path, $admin_path . '/' );
	}

	/**
	 * WP default post-login targets for users who can read but not edit posts.
	 */
	private static function is_wp_profile_or_admin_root( string $url ): bool {
		$path = untrailingslashit( strtolower( (string) wp_parse_url( $url, PHP_URL_PATH ) ) );
		if ( '' === $path ) {
			return true;
		}

		$admin   = untrailingslashit( strtolower( (string) wp_parse_url( admin_url(), PHP_URL_PATH ) ) );
		$profile = untrailingslashit( strtolower( (string) wp_parse_url( admin_url( 'profile.php' ), PHP_URL_PATH ) ) );

		if ( $path === $admin || str_ends_with( $path, '/wp-admin' ) ) {
			return true;
		}

		return $path === $profile;
	}

	/**
	 * Whether a URL is a same-site front-end destination (not wp-admin / login).
	 */
	private static function is_front_end_url( string $url ): bool {
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		$path = untrailingslashit( strtolower( $path ) );

		if ( '' === $path || '/' === $path ) {
			return true;
		}

		$admin_path = untrailingslashit( strtolower( (string) wp_parse_url( admin_url(), PHP_URL_PATH ) ) );
		$login_path = untrailingslashit( strtolower( (string) wp_parse_url( wp_login_url(), PHP_URL_PATH ) ) );

		if ( '' !== $admin_path && str_starts_with( $path, $admin_path ) ) {
			return false;
		}

		if ( '' !== $login_path && $path === $login_path ) {
			return false;
		}

		$home_host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$url_host  = (string) wp_parse_url( $url, PHP_URL_HOST );

		if ( '' !== $url_host && '' !== $home_host && strcasecmp( $url_host, $home_host ) !== 0 ) {
			return false;
		}

		return true;
	}
}
