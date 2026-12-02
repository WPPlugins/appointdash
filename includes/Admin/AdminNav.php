<?php
/**
 * Admin navigation items for the app shell sidebar.
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Admin;

use AmtekBooking\Core\Capabilities;
use AmtekBooking\Support\Labels;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds capability-aware nav items for the fullscreen admin UI.
 */
final class AdminNav {

	/**
	 * @return array<int, array{slug:string,label:string,icon:string,url:string}>
	 */
	public static function items(): array {
		$items = array();
		$menu_cap = Capabilities::menu_capability();

		$candidates = array(
			array(
				'slug'  => AdminMenu::MENU_SLUG,
				'label' => __( 'Dashboard', 'appointdash' ),
				'icon'  => 'dashicons-dashboard',
				'cap'   => $menu_cap,
			),
			array(
				'slug'  => 'appointdash-analytics',
				'label' => __( 'Analytics', 'appointdash' ),
				'icon'  => 'dashicons-chart-area',
				'cap'   => current_user_can( 'appointdash_view_reports' ) ? 'appointdash_view_reports' : 'appointdash_manage_bookings',
			),
			array(
				'slug'  => 'appointdash-bookings',
				'label' => __( 'Bookings', 'appointdash' ),
				'icon'  => 'dashicons-media-text',
				'cap'   => $menu_cap,
			),
			array(
				'slug'  => 'appointdash-calendar',
				'label' => __( 'Calendar', 'appointdash' ),
				'icon'  => 'dashicons-calendar',
				'cap'   => 'appointdash_manage_bookings',
			),
		);

		if ( current_user_can( 'appointdash_manage_staff' ) ) {
			$candidates[] = array(
				'slug'  => 'appointdash-staff',
				'label' => Labels::plural( 'staff' ),
				'icon'  => 'dashicons-groups',
				'cap'   => 'appointdash_manage_staff',
			);
		} elseif ( current_user_can( 'appointdash_manage_own_schedule' ) ) {
			$candidates[] = array(
				'slug'  => 'appointdash-staff',
				'label' => __( 'My Schedule', 'appointdash' ),
				'icon'  => 'dashicons-clock',
				'cap'   => 'appointdash_manage_own_schedule',
			);
			$own = Capabilities::current_staff_id();
			$candidates[] = array(
				'slug'  => 'appointdash-agent-profile',
				'label' => __( 'My Profile', 'appointdash' ),
				'icon'  => 'dashicons-admin-users',
				'cap'   => 'appointdash_manage_own_schedule',
				'url'   => $own
					? admin_url( 'admin.php?page=appointdash-staff&action=edit&id=' . (int) $own . '&appointdash_panel=profile' )
					: admin_url( 'admin.php?page=appointdash-staff&appointdash_panel=profile' ),
			);
		}

		if ( current_user_can( 'appointdash_manage_bookings' ) ) {
			// Staff → Customers → Services → Locations. Optional pages are added below when their classes are installed.
			$candidates[] = array(
				'slug'  => 'appointdash-customers',
				'label' => __( 'Customers', 'appointdash' ),
				'icon'  => 'dashicons-id',
				'cap'   => 'appointdash_manage_customers',
			);
			$candidates[] = array(
				'slug'  => 'appointdash-customer-tags',
				'label' => __( 'Tags', 'appointdash' ),
				'icon'  => 'dashicons-tag',
				'cap'   => 'appointdash_manage_customers',
			);
			$candidates[] = array(
				'slug'  => 'appointdash-services',
				'label' => Labels::plural( 'service' ),
				'icon'  => 'dashicons-hammer',
				'cap'   => 'appointdash_manage_services',
			);
			$candidates[] = array(
				'slug'  => 'appointdash-locations',
				'label' => Labels::plural( 'location' ),
				'icon'  => 'dashicons-location',
				'cap'   => 'appointdash_manage_locations',
			);
			if ( current_user_can( 'appointdash_export_data' ) || current_user_can( 'appointdash_import_data' ) ) {
				$candidates[] = array(
					'slug'  => 'appointdash-tools',
					'label' => __( 'Tools', 'appointdash' ),
					'icon'  => 'dashicons-database-export',
					'cap'   => current_user_can( 'appointdash_export_data' ) ? 'appointdash_export_data' : 'appointdash_import_data',
				);
			}
			$candidates[] = array(
				'slug'  => 'appointdash-settings',
				'label' => __( 'Settings', 'appointdash' ),
				'icon'  => 'dashicons-admin-generic',
				'cap'   => 'appointdash_manage_settings',
			);
		} elseif ( Capabilities::can_add_customers() ) {
			$candidates[] = array(
				'slug'  => 'appointdash-customers',
				'label' => __( 'Customers', 'appointdash' ),
				'icon'  => 'dashicons-id',
				'cap'   => 'appointdash_view_own_bookings',
			);
		}


		foreach ( $candidates as $item ) {
			if ( ! current_user_can( $item['cap'] ) ) {
				continue;
			}

			$items[] = array(
				'slug'  => $item['slug'],
				'label' => $item['label'],
				'icon'  => $item['icon'],
				'url'   => $item['url'] ?? admin_url( 'admin.php?page=' . $item['slug'] ),
			);
		}

		return $items;
	}

	/**
	 * Current plugin admin page slug, or empty string.
	 */
	public static function current_page(): string {
		if ( ! isset( $_GET['page'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return '';
		}

		$page = sanitize_key( wp_unslash( $_GET['page'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		// Agent profile panel shares appointdash-staff but highlights My Profile in the shell.
		if ( 'appointdash-staff' === $page ) {
			$panel = isset( $_GET['appointdash_panel'] ) ? sanitize_key( wp_unslash( (string) $_GET['appointdash_panel'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( 'profile' === $panel ) {
				return 'appointdash-agent-profile';
			}
		}

		if ( str_starts_with( $page, 'appointdash-' ) ) {
			return $page;
		}

		// Top-level dashboard and its subpages.
		if ( AdminMenu::MENU_SLUG === $page || str_starts_with( $page, AdminMenu::MENU_SLUG . '-' ) ) {
			return $page;
		}

		return '';
	}

	/**
	 * Screens that keep the normal WordPress admin notices visible instead of
	 * routing them into the app shell.
	 */
	public static function is_plain_notice_screen(): bool {
		$plain = false;


		return $plain;
	}
}
