<?php
/**
 * Roles and capabilities management.
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Core;

use AmtekBooking\Database\Repositories\SettingsRepository;
use AmtekBooking\Database\Repositories\StaffRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers plugin capabilities and custom staff / manager roles.
 */
final class Capabilities {

	/**
	 * Agent (staff) role slug.
	 */
	public const STAFF_ROLE = 'appointdash_staff';

	/**
	 * Manager role slug (Milestone 08 Phase 8.4).
	 */
	public const MANAGER_ROLE = 'appointdash_manager';

	/**
	 * User meta: portal customer login — still a WP subscriber; hidden from Users → All.
	 */
	public const USER_META_HIDE_FROM_USERS = 'appointdash_hide_from_users';

	/**
	 * User meta: the WordPress account was created by AppointDash (customer sign-up
	 * or admin "add customer"). Only these accounts may have their email or
	 * password changed by a customer manager without WordPress's edit_user.
	 * Set once at creation; never added to existing accounts.
	 */
	public const USER_META_CREATED_BY_PLUGIN = 'appointdash_created_account';

	/**
	 * Legacy role briefly introduced then rolled back — converted back to subscriber.
	 */
	private const LEGACY_CUSTOMER_ROLE = 'appointdash_customer';

	/**
	 * Setting key: when on, Agents may add customers (off by default).
	 */
	public const SETTING_AGENT_CAN_ADD_CUSTOMERS = 'agent_can_add_customers';

	/**
	 * Capabilities granted to administrators (full management).
	 *
	 * @var string[]
	 */
	private const ADMIN_CAPS = array(
		'appointdash_manage_settings',
		'appointdash_manage_staff',
		'appointdash_manage_services',
		'appointdash_manage_locations',
		'appointdash_manage_bookings',
		'appointdash_manage_customers',
		'appointdash_view_reports',
		'appointdash_export_data',
		'appointdash_import_data',
		'appointdash_view_own_bookings',
		'appointdash_manage_own_bookings',
		'appointdash_manage_own_schedule',
	);

	/**
	 * Manager caps: operational CRUD + reports, no settings or tools.
	 *
	 * @var string[]
	 */
	private const MANAGER_CAPS = array(
		'appointdash_manage_staff',
		'appointdash_manage_services',
		'appointdash_manage_locations',
		'appointdash_manage_bookings',
		'appointdash_manage_customers',
		'appointdash_view_reports',
		'appointdash_view_own_bookings',
		'appointdash_manage_own_bookings',
		'appointdash_manage_own_schedule',
	);

	/**
	 * Capabilities granted to the staff (Agent) role.
	 *
	 * @var string[]
	 */
	private const STAFF_CAPS = array(
		'appointdash_view_own_bookings',
		'appointdash_manage_own_bookings',
		'appointdash_manage_own_schedule',
	);

	/**
	 * Register admin Users-list filters (hide flagged customer logins from “All”).
	 */
	public static function register(): void {
		add_action( 'pre_get_users', array( self::class, 'exclude_customers_from_users_list' ) );
		add_action( 'set_user_role', array( self::class, 'on_user_role_change' ), 10, 2 );
		add_action( 'add_user_role', array( self::class, 'on_user_role_change' ), 10, 2 );
	}

	/**
	 * Add capabilities and roles. Idempotent — safe on activation and upgrades.
	 */
	public static function install(): void {
		$admin = get_role( 'administrator' );

		if ( $admin ) {
			foreach ( self::ADMIN_CAPS as $cap ) {
				$admin->add_cap( $cap );
			}
		}

		self::ensure_role(
			self::MANAGER_ROLE,
			__( 'AppointDash Manager', 'appointdash' ),
			self::MANAGER_CAPS
		);

		self::ensure_role(
			self::STAFF_ROLE,
			__( 'AppointDash Agent', 'appointdash' ),
			self::STAFF_CAPS
		);

		// Roll back the short-lived dedicated customer role if it exists.
		if ( get_role( self::LEGACY_CUSTOMER_ROLE ) ) {
			remove_role( self::LEGACY_CUSTOMER_ROLE );
		}
	}

	/**
	 * Remove plugin capabilities and custom roles. Called on uninstall.
	 */
	public static function remove(): void {
		$admin = get_role( 'administrator' );

		if ( $admin ) {
			foreach ( self::ADMIN_CAPS as $cap ) {
				$admin->remove_cap( $cap );
			}
		}

		foreach ( array( self::MANAGER_ROLE, self::STAFF_ROLE, self::LEGACY_CUSTOMER_ROLE ) as $role ) {
			if ( get_role( $role ) ) {
				remove_role( $role );
			}
		}
	}

	/**
	 * Flag a subscriber-only login as an AppointDash portal customer (hide from Users).
	 *
	 * Role stays subscriber. Admins / managers / agents are never flagged.
	 */
	public static function mark_portal_customer( int $user_id ): void {
		if ( $user_id <= 0 ) {
			return;
		}

		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return;
		}

		$roles = array_values( (array) $user->roles );

		// Undo legacy role if someone landed there briefly.
		if ( 1 === count( $roles ) && self::LEGACY_CUSTOMER_ROLE === $roles[0] ) {
			$user->set_role( 'subscriber' );
			$roles = array( 'subscriber' );
		}

		if ( 1 !== count( $roles ) || 'subscriber' !== $roles[0] ) {
			return;
		}

		update_user_meta( $user_id, self::USER_META_HIDE_FROM_USERS, '1' );
	}

	/**
	 * Keep flagged portal customers out of Users → All.
	 *
	 * Pass ?appointdash_show_customers=1 to list them for support.
	 *
	 * @param \WP_User_Query $query User query.
	 */
	public static function exclude_customers_from_users_list( $query ): void {
		if ( ! is_admin() || ! $query instanceof \WP_User_Query ) {
			return;
		}

		global $pagenow;
		if ( 'users.php' !== (string) $pagenow ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! empty( $_GET['appointdash_show_customers'] ) ) {
			return;
		}

		$meta_query = $query->get( 'meta_query' );
		$meta_query = is_array( $meta_query ) ? $meta_query : array();

		$meta_query[] = array(
			'relation' => 'OR',
			array(
				'key'     => self::USER_META_HIDE_FROM_USERS,
				'compare' => 'NOT EXISTS',
			),
			array(
				'key'     => self::USER_META_HIDE_FROM_USERS,
				'value'   => '1',
				'compare' => '!=',
			),
		);

		$query->set( 'meta_query', $meta_query );
	}

	/**
	 * Whether the current user has the given plugin capability.
	 *
	 * @param string $capability Capability slug.
	 */
	public static function current_user_can( string $capability ): bool {
		return current_user_can( $capability );
	}

	/**
	 * Whether the current user can manage the plugin at all (any admin cap).
	 */
	public static function current_user_can_manage(): bool {
		foreach ( self::ADMIN_CAPS as $cap ) {
			if ( current_user_can( $cap ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether the current user is an Agent (staff role), not a full manager/admin.
	 */
	public static function is_agent(): bool {
		$user = wp_get_current_user();
		if ( ! $user || ! $user->exists() ) {
			return false;
		}

		return in_array( self::STAFF_ROLE, (array) $user->roles, true )
			&& ! current_user_can( 'appointdash_manage_customers' )
			&& ! current_user_can( 'appointdash_manage_settings' );
	}

	/**
	 * Whether Agents may add customers (admin/manager toggle, default off).
	 */
	public static function agent_can_add_customers_enabled(): bool {
		return ! empty( ( new SettingsRepository() )->get( self::SETTING_AGENT_CAN_ADD_CUSTOMERS, 0 ) );
	}

	/**
	 * Whether the current user may create a customer record.
	 *
	 * Full customer managers always can. Agents can only when the toggle is on.
	 */
	public static function can_add_customers(): bool {
		if ( current_user_can( 'appointdash_manage_customers' ) ) {
			return true;
		}

		if ( ! self::is_agent() ) {
			return false;
		}

		return self::agent_can_add_customers_enabled()
			&& current_user_can( 'appointdash_view_own_bookings' );
	}

	/**
	 * Whether the current user may open the Customers admin screen at all.
	 */
	public static function can_access_customers(): bool {
		return current_user_can( 'appointdash_manage_customers' ) || self::can_add_customers();
	}

	/**
	 * Staff row ID linked to the current WP user, or null if none / not applicable.
	 *
	 * Used to scope Agent dashboards and booking lists to their own appointments.
	 */
	public static function current_staff_id(): ?int {
		$user_id = get_current_user_id();
		if ( $user_id <= 0 ) {
			return null;
		}

		$staff = ( new StaffRepository() )->find_by_wp_user_id( $user_id );
		return $staff ? (int) $staff->id : null;
	}

	/**
	 * Booking list/dashboard filters forcing "own staff only" for Agents.
	 *
	 * When the Agent has no linked staff profile, returns an impossible staff_id
	 * so queries return empty rather than leaking every booking on the site.
	 *
	 * @return array{staff_id:int}|array{}
	 */
	public static function own_booking_scope(): array {
		if ( current_user_can( 'appointdash_manage_bookings' ) ) {
			return array();
		}

		$staff_id = self::current_staff_id();
		return array(
			'staff_id' => $staff_id ?? -1,
		);
	}

	/**
	 * The capability required to access the top-level admin menu.
	 */
	public static function menu_capability(): string {
		if ( current_user_can( 'appointdash_manage_bookings' ) ) {
			return 'appointdash_manage_bookings';
		}
		if ( current_user_can( 'appointdash_view_reports' ) ) {
			return 'appointdash_view_reports';
		}
		if ( current_user_can( 'appointdash_view_own_bookings' ) ) {
			return 'appointdash_view_own_bookings';
		}
		return 'appointdash_manage_bookings';
	}

	/**
	 * @param string   $slug Role slug.
	 * @param string   $label Display name.
	 * @param string[] $caps Capability list.
	 */
	private static function ensure_role( string $slug, string $label, array $caps ): void {
		$role = get_role( $slug );

		if ( ! $role ) {
			$role = add_role( $slug, $label, array( 'read' => true ) );
		}

		if ( ! $role ) {
			return;
		}

		foreach ( $caps as $cap ) {
			$role->add_cap( $cap );
		}

		// Always keep read so Agents/Managers can enter wp-admin.
		$role->add_cap( 'read' );

		// Managers must never retain settings/tools caps if a prior version granted them.
		if ( self::MANAGER_ROLE === $slug ) {
			foreach ( array( 'appointdash_manage_settings', 'appointdash_export_data', 'appointdash_import_data' ) as $denied ) {
				$role->remove_cap( $denied );
			}
		}

		// Keep the display name current so existing installs pick up renames
		// (e.g. Booking Manager → AppointDash Manager) without re-adding the role.
		$wp_roles = wp_roles();
		$current  = (string) ( $wp_roles->roles[ $slug ]['name'] ?? '' );
		if ( $current !== $label ) {
			$wp_roles->roles[ $slug ]['name'] = $label;
			$wp_roles->role_names[ $slug ]    = $label;
			update_option( $wp_roles->role_key, $wp_roles->roles );
		}
	}

	/**
	 * When a login becomes Agent/Manager, drop the portal hide flag so Users + admin work.
	 *
	 * @param int    $user_id User ID.
	 * @param string $role    Role slug just set/added.
	 */
	public static function on_user_role_change( int $user_id, string $role ): void {
		if ( $user_id <= 0 ) {
			return;
		}

		if ( ! in_array( $role, array( self::STAFF_ROLE, self::MANAGER_ROLE, 'administrator' ), true ) ) {
			return;
		}

		delete_user_meta( $user_id, self::USER_META_HIDE_FROM_USERS );
	}
}
