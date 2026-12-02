<?php
/**
 * Admin menu registration.
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Admin;

use AmtekBooking\Admin\Pages\AnalyticsPage;
use AmtekBooking\Admin\Pages\BookingsPage;
use AmtekBooking\Admin\Pages\CalendarPage;
use AmtekBooking\Admin\Pages\CustomersPage;
use AmtekBooking\Admin\Pages\CustomerTagsPage;
use AmtekBooking\Admin\Pages\DashboardPage;
use AmtekBooking\Admin\Pages\ToolsPage;
use AmtekBooking\Admin\Pages\LocationsPage;
use AmtekBooking\Admin\Pages\ServicesPage;
use AmtekBooking\Admin\Pages\SettingsPage;
use AmtekBooking\Admin\Pages\StaffPage;
use AmtekBooking\Core\Capabilities;
use AmtekBooking\Support\Labels;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the AppointDash admin menu and pages.
 */
final class AdminMenu {

	/**
	 * Top-level + dashboard page slug.
	 */
	public const MENU_SLUG = 'appointdash';

	private DashboardPage $dashboard;
	private AnalyticsPage $analytics;
	private BookingsPage $bookings;
	private CalendarPage $calendar;
	private StaffPage $staff;
	private ServicesPage $services;
	private LocationsPage $locations;
	private CustomersPage $customers;
	private CustomerTagsPage $customer_tags;
	private ToolsPage $tools;
	private SettingsPage $settings;

	public function __construct() {
		$this->dashboard     = new DashboardPage();
		$this->analytics     = new AnalyticsPage();
		$this->bookings      = new BookingsPage();
		$this->calendar      = new CalendarPage();
		$this->staff         = new StaffPage();
		$this->services      = new ServicesPage();
		$this->locations     = new LocationsPage();
		$this->customers     = new CustomersPage();
		$this->customer_tags = new CustomerTagsPage();
		$this->tools         = new ToolsPage();
		$this->settings      = new SettingsPage();
	}

	/**
	 * Optional admin page, instantiated only when its module is installed.
	 *
	 * @param class-string $class Page class.
	 */
	private static function optional_page( string $class ): ?object {
		if ( ! class_exists( $class, true ) ) {
			return null;
		}

		return new $class();
	}

	public function register(): void {
		$this->staff->register_handlers();
		$this->services->register_handlers();
		$this->locations->register_handlers();
		$this->customers->register_handlers();
		$this->customer_tags->register_handlers();
		$this->tools->register_handlers();
		$this->settings->register_handlers();
		$this->bookings->register_handlers();
		$this->calendar->register_handlers();

		add_action( 'admin_menu', array( $this, 'add_menus' ) );
		add_action( 'admin_init', array( $this, 'redirect_legacy_dashboard_slug' ), 1 );
		add_action( 'admin_enqueue_scripts', array( $this, 'hide_wp_submenu_flyout' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'force_toplevel_navigation' ) );
	}

	/**
	 * Bookmarks that still use a previous page slug keep working.
	 */
	public function redirect_legacy_dashboard_slug(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$page   = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( (string) $_GET['page'] ) ) : '';
		$target = \AmtekBooking\Support\LegacyPrefix::admin_page( $page );
		if ( '' === $target ) {
			return;
		}

		// Preserve other query args.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$raw = wp_unslash( $_GET );
		$args = array();
		if ( is_array( $raw ) ) {
			foreach ( $raw as $key => $value ) {
				if ( ! is_string( $key ) ) {
					continue;
				}
				$safe_key = sanitize_key( $key );
				if ( '' === $safe_key ) {
					continue;
				}
				if ( is_array( $value ) ) {
					continue;
				}
				$args[ $safe_key ] = rawurlencode( sanitize_text_field( (string) $value ) );
			}
		}
		$args['page'] = $target;
		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}

	public function add_menus(): void {
		$cap  = Capabilities::menu_capability();
		$slug = self::MENU_SLUG;

		add_menu_page(
			__( 'AppointDash', 'appointdash' ),
			__( 'AppointDash', 'appointdash' ),
			$cap,
			$slug,
			array( $this->dashboard, 'render' ),
			'dashicons-calendar-alt',
			26
		);

		add_submenu_page( $slug, __( 'Dashboard', 'appointdash' ), __( 'Dashboard', 'appointdash' ), $cap, $slug, array( $this->dashboard, 'render' ) );
		if ( current_user_can( 'appointdash_view_reports' ) || current_user_can( 'appointdash_manage_bookings' ) ) {
			$reports_cap = current_user_can( 'appointdash_view_reports' ) ? 'appointdash_view_reports' : 'appointdash_manage_bookings';
			add_submenu_page( $slug, __( 'Analytics', 'appointdash' ), __( 'Analytics', 'appointdash' ), $reports_cap, 'appointdash-analytics', array( $this->analytics, 'render' ) );
		}
		add_submenu_page( $slug, __( 'Bookings', 'appointdash' ), __( 'Bookings', 'appointdash' ), $cap, 'appointdash-bookings', array( $this->bookings, 'render' ) );

		if ( $this->is_full_admin() ) {
			add_submenu_page( $slug, __( 'Calendar', 'appointdash' ), __( 'Calendar', 'appointdash' ), 'appointdash_manage_bookings', 'appointdash-calendar', array( $this->calendar, 'render' ) );
		}

		if ( current_user_can( 'appointdash_manage_staff' ) || current_user_can( 'appointdash_manage_own_schedule' ) ) {
			$staff_cap = current_user_can( 'appointdash_manage_staff' ) ? 'appointdash_manage_staff' : 'appointdash_manage_own_schedule';
			$staff_label = current_user_can( 'appointdash_manage_staff' ) ? Labels::plural( 'staff' ) : __( 'My Schedule', 'appointdash' );
			add_submenu_page( $slug, $staff_label, $staff_label, $staff_cap, 'appointdash-staff', array( $this->staff, 'render' ) );
		}

		if ( $this->is_full_admin() ) {
			// Match app shell: Staff → Customers → Tags → Services → Locations.
			add_submenu_page( $slug, __( 'Customers', 'appointdash' ), __( 'Customers', 'appointdash' ), 'appointdash_manage_customers', 'appointdash-customers', array( $this->customers, 'render' ) );
			add_submenu_page( $slug, __( 'Customer Tags', 'appointdash' ), __( 'Customer Tags', 'appointdash' ), 'appointdash_manage_customers', 'appointdash-customer-tags', array( $this->customer_tags, 'render' ) );
			add_submenu_page( $slug, Labels::plural( 'service' ), Labels::plural( 'service' ), 'appointdash_manage_services', 'appointdash-services', array( $this->services, 'render' ) );
			add_submenu_page( $slug, Labels::plural( 'location' ), Labels::plural( 'location' ), 'appointdash_manage_locations', 'appointdash-locations', array( $this->locations, 'render' ) );
			if ( current_user_can( 'appointdash_export_data' ) || current_user_can( 'appointdash_import_data' ) ) {
				$tools_cap = current_user_can( 'appointdash_export_data' ) ? 'appointdash_export_data' : 'appointdash_import_data';
				add_submenu_page( $slug, __( 'Tools', 'appointdash' ), __( 'Tools', 'appointdash' ), $tools_cap, 'appointdash-tools', array( $this->tools, 'render' ) );
			}
			add_submenu_page( $slug, __( 'Settings', 'appointdash' ), __( 'Settings', 'appointdash' ), 'appointdash_manage_settings', 'appointdash-settings', array( $this->settings, 'render' ) );
		} elseif ( Capabilities::can_add_customers() ) {
			// Agents with the optional "add customer" permission — page itself enforces create-only.
			add_submenu_page( $slug, __( 'Customers', 'appointdash' ), __( 'Customers', 'appointdash' ), 'appointdash_view_own_bookings', 'appointdash-customers', array( $this->customers, 'render' ) );
		}
	}

	/**
	 * Hide the WP admin submenu UI for AppointDash.
	 * Pages stay registered for capability checks; navigation is via the app sidebar.
	 * On mobile, JS forces the top-level item to open the fullscreen app.
	 */
	public function hide_wp_submenu_flyout(): void {
		$top = 'toplevel_page_' . self::MENU_SLUG;
		$css = sprintf(
			'#adminmenu li#%1$s .wp-submenu,
			#adminmenu li#%1$s.opensub .wp-submenu,
			#adminmenu li#%1$s:hover .wp-submenu,
			#adminmenu li#%1$s.wp-has-current-submenu .wp-submenu {
				display: none !important;
			}
			#adminmenu li#%1$s .wp-menu-arrow {
				display: none !important;
			}',
			$top
		);
		wp_register_style( 'appointdash-hide-wp-submenu', false, array(), APPOINTDASH_VERSION );
		wp_enqueue_style( 'appointdash-hide-wp-submenu' );
		wp_add_inline_style( 'appointdash-hide-wp-submenu', $css );
	}

	/**
	 * Mobile WP admin expands parent items with children instead of navigating.
	 * Force AppointDash to open the fullscreen dashboard app.
	 */
	public function force_toplevel_navigation(): void {
		$top = 'toplevel_page_' . self::MENU_SLUG;
		$url = admin_url( 'admin.php?page=' . self::MENU_SLUG );
		$js  = sprintf(
			'(function(){
				var link = document.querySelector("#adminmenu li#%s > a.menu-top");
				if (!link) return;
				link.addEventListener("click", function(e) {
					if (window.matchMedia && window.matchMedia("(max-width: 782px)").matches) {
						e.preventDefault();
						e.stopImmediatePropagation();
						window.location.href = %s;
					}
				}, true);
			})();',
			esc_js( $top ),
			wp_json_encode( $url )
		);
		wp_register_script( 'appointdash-force-toplevel-nav', false, array(), APPOINTDASH_VERSION, true );
		wp_enqueue_script( 'appointdash-force-toplevel-nav' );
		wp_add_inline_script( 'appointdash-force-toplevel-nav', $js );
	}

	private function is_full_admin(): bool {
		return current_user_can( 'appointdash_manage_settings' )
			|| current_user_can( 'appointdash_manage_services' )
			|| current_user_can( 'appointdash_manage_locations' )
			|| current_user_can( 'appointdash_manage_customers' );
	}
}
