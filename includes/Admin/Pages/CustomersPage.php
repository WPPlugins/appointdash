<?php
/**
 * Customers admin CRUD.
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Admin\Pages;

use AmtekBooking\Admin\View;
use AmtekBooking\Core\Capabilities;
use AmtekBooking\Database\Repositories\BookingRepository;
use AmtekBooking\Database\Repositories\CustomerRepository;
use AmtekBooking\Database\Repositories\CustomerTagRepository;
use AmtekBooking\Database\Repositories\ServiceRepository;
use AmtekBooking\Database\Repositories\SettingsRepository;
use AmtekBooking\Database\Repositories\StaffRepository;
use AmtekBooking\Domain\Customer\CustomerService;
use AmtekBooking\Support\Sanitizer;
use AmtekBooking\Support\Timezone;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound

final class CustomersPage {

	private CustomerRepository $customers;
	private CustomerTagRepository $tags;
	private CustomerService $service;
	private BookingRepository $bookings;
	private SettingsRepository $settings;

	public function __construct() {
		$this->customers = new CustomerRepository();
		$this->tags      = new CustomerTagRepository();
		$this->service   = new CustomerService();
		$this->bookings  = new BookingRepository();
		$this->settings  = new SettingsRepository();
	}

	public function register_handlers(): void {
		add_action( 'admin_init', array( $this, 'handle_requests' ) );
	}

	public function handle_requests(): void {
		if ( ! isset( $_GET['page'] ) || 'appointdash-customers' !== $_GET['page'] ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}

		if ( isset( $_GET['action'], $_GET['id'], $_GET['_wpnonce'] ) && 'delete' === $_GET['action'] ) { // phpcs:ignore WordPress.Security.NonceVerification
			$this->handle_delete();
			return;
		}

		if ( isset( $_GET['action'], $_GET['id'], $_GET['_wpnonce'] ) && 'send_password_email' === $_GET['action'] ) { // phpcs:ignore WordPress.Security.NonceVerification
			$this->handle_send_password_email();
			return;
		}

		if ( isset( $_POST['appointdash_customer_nonce'], $_POST['appointdash_customer_save'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$this->handle_save();
		}
	}

	public function render(): void {
		if ( ! Capabilities::can_access_customers() ) {
			wp_die( esc_html__( 'You do not have permission to manage customers.', 'appointdash' ) );
		}

		$action = isset( $_GET['action'] ) ? sanitize_text_field( wp_unslash( $_GET['action'] ) ) : 'list'; // phpcs:ignore WordPress.Security.NonceVerification

		if ( 'add' === $action ) {
			if ( ! Capabilities::can_add_customers() ) {
				wp_die( esc_html__( 'You do not have permission to add customers.', 'appointdash' ) );
			}
			$this->render_form( 'add' );
			return;
		}

		if ( 'edit' === $action ) {
			if ( ! current_user_can( 'appointdash_manage_customers' ) ) {
				wp_die( esc_html__( 'You do not have permission to edit customers.', 'appointdash' ) );
			}
			$this->render_form( 'edit' );
			return;
		}

		$this->render_list();
	}

	private function render_list(): void {
		$filters = array(
			'search'  => isset( $_GET['search'] ) ? sanitize_text_field( wp_unslash( $_GET['search'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification
			'status'  => isset( $_GET['status'] ) ? Sanitizer::status( sanitize_text_field( wp_unslash( $_GET['status'] ) ), array( 'active', 'blocked' ), '' ) : '', // phpcs:ignore WordPress.Security.NonceVerification
			'tag_id'  => isset( $_GET['tag_id'] ) ? absint( $_GET['tag_id'] ) : 0, // phpcs:ignore WordPress.Security.NonceVerification
			'sort_by' => isset( $_GET['sort_by'] ) ? sanitize_text_field( wp_unslash( $_GET['sort_by'] ) ) : 'created_at_utc', // phpcs:ignore WordPress.Security.NonceVerification
			'order'   => isset( $_GET['order'] ) ? sanitize_text_field( wp_unslash( $_GET['order'] ) ) : 'desc', // phpcs:ignore WordPress.Security.NonceVerification
		);

		$items = $this->customers->search_and_filter( $filters );
		$ids   = array_map(
			static function ( $row ): int {
				return (int) $row->id;
			},
			$items
		);

		View::render(
			'customers/list',
			array(
				'customers'              => $items,
				'booking_counts'         => $this->customers->get_booking_counts_map( $ids ),
				'tags_map'               => $this->tags->get_tags_map_for_customers( $ids ),
				'all_tags'               => $this->tags->all_ordered(),
				'filters'                => $filters,
				'can_manage_customers' => current_user_can( 'appointdash_manage_customers' ),
				'can_add_customers'    => Capabilities::can_add_customers(),
				'notice'               => $this->get_notice(),
				'errors'               => $this->get_errors(),
			)
		);
	}

	private function render_form( string $action ): void {
		$id   = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		$item = 'edit' === $action ? $this->customers->find( $id ) : null;

		if ( 'edit' === $action && ! $item ) {
			wp_die( esc_html__( 'Customer not found.', 'appointdash' ) );
		}

		$default_tz = (string) $this->settings->get( 'default_timezone', 'America/New_York' );
		$bookings   = array();
		$staff_map  = array();
		$service_map = array();

		if ( $item ) {
			$bookings = $this->bookings->search_and_filter(
				array( 'customer_id' => (int) $item->id )
			);

			$staff_ids = array();
			$service_ids = array();
			foreach ( $bookings as $booking ) {
				$staff_ids[]   = (int) $booking->staff_id;
				$service_ids[] = (int) $booking->service_id;
			}

			$staff_repo   = new StaffRepository();
			$service_repo = new ServiceRepository();
			foreach ( array_unique( $staff_ids ) as $staff_id ) {
				$staff = $staff_repo->find( $staff_id );
				if ( $staff ) {
					$staff_map[ $staff_id ] = (string) $staff->display_name;
				}
			}
			foreach ( array_unique( $service_ids ) as $service_id ) {
				$service = $service_repo->find( $service_id );
				if ( $service ) {
					$service_map[ $service_id ] = (string) $service->name;
				}
			}
		}

		$selected_tag_ids = array();
		if ( $item ) {
			$selected_tag_ids = array_map(
				static function ( $tag ): int {
					return (int) $tag->id;
				},
				$this->tags->get_tags_for_customer( (int) $item->id )
			);
		}

		View::render(
			'customers/form',
			array(
				'action'           => $action,
				'item'             => $item,
				'timezones'        => Timezone::choices(),
				'bookings'         => $bookings,
				'staff_map'        => $staff_map,
				'service_map'      => $service_map,
				'all_tags'         => $this->tags->all_ordered(),
				'selected_tag_ids' => $selected_tag_ids,
				'booking_count'    => $item ? $this->customers->count_bookings( (int) $item->id ) : 0,
				'timezone_display' => $default_tz,
				'notice'           => $this->get_notice(),
				'errors'           => $this->get_errors(),
			)
		);
	}

	private function handle_save(): void {
		$id = absint( $_POST['customer_id'] ?? 0 );

		if ( $id > 0 ) {
			if ( ! current_user_can( 'appointdash_manage_customers' ) ) {
				wp_die( esc_html__( 'Permission denied.', 'appointdash' ) );
			}
		} elseif ( ! Capabilities::can_add_customers() ) {
			wp_die( esc_html__( 'Permission denied.', 'appointdash' ) );
		}

		check_admin_referer( 'appointdash_customer_save', 'appointdash_customer_nonce' );

		$data = array(
			'first_name'         => sanitize_text_field( wp_unslash( $_POST['first_name'] ?? '' ) ),
			'last_name'          => sanitize_text_field( wp_unslash( $_POST['last_name'] ?? '' ) ),
			'email'              => sanitize_email( wp_unslash( $_POST['email'] ?? '' ) ),
			'phone'              => sanitize_text_field( wp_unslash( $_POST['phone'] ?? '' ) ),
			'timezone'           => sanitize_text_field( wp_unslash( $_POST['timezone'] ?? '' ) ),
			'status'             => Sanitizer::status( sanitize_text_field( wp_unslash( $_POST['status'] ?? 'active' ) ), array( 'active', 'blocked' ), 'active' ),
			'notes'              => sanitize_textarea_field( wp_unslash( $_POST['notes'] ?? '' ) ),
			'password'           => isset( $_POST['password'] ) ? (string) wp_unslash( $_POST['password'] ) : '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			'send_account_email' => ! empty( $_POST['send_account_email'] ),
		);

		if ( $id > 0 ) {
			$result      = $this->service->admin_update( $id, $data );
			$message     = 'updated';
			$customer_id = $id;
		} else {
			$result      = $this->service->admin_create( $data );
			$message     = ! empty( $result['account_email_sent'] ) ? 'created_email' : 'created';
			$customer_id = (int) ( $result['customer_id'] ?? 0 );
		}

		if ( ! $result['success'] ) {
			$this->store_errors( $result['errors'] ?? array( __( 'Unable to save customer.', 'appointdash' ) ) );
			$redirect = $id > 0
				? admin_url( 'admin.php?page=appointdash-customers&action=edit&id=' . $id )
				: admin_url( 'admin.php?page=appointdash-customers&action=add' );
			wp_safe_redirect( $redirect );
			exit;
		}

		if ( $customer_id > 0 ) {
			/**
			 * Generic activity log payload (Milestone 08 Phase 8.7).
			 *
			 * @param array<string,mixed> $payload Action payload.
			 */
			do_action(
				'appointdash_activity_log',
				array(
					'action'      => $id > 0 ? 'customer.updated' : 'customer.created',
					'object_type' => 'customer',
					'object_id'   => $customer_id,
					'summary'     => $id > 0
						? sprintf(
							/* translators: %d: customer ID */
							__( 'Customer #%d updated', 'appointdash' ),
							$customer_id
						)
						: sprintf(
							/* translators: %d: customer ID */
							__( 'Customer #%d created', 'appointdash' ),
							$customer_id
						),
				)
			);
		}

		// Agents may create but not edit — send them back to the list after add.
		if ( $id <= 0 && ! current_user_can( 'appointdash_manage_customers' ) ) {
			$this->store_notice( $message );
			wp_safe_redirect( admin_url( 'admin.php?page=appointdash-customers' ) );
			exit;
		}

		$tag_ids = isset( $_POST['tag_ids'] ) && is_array( $_POST['tag_ids'] )
			? array_map( 'absint', wp_unslash( $_POST['tag_ids'] ) )
			: array();
		$this->tags->set_customer_tags( $customer_id, $tag_ids );

		$this->store_notice( $message );
		wp_safe_redirect( admin_url( 'admin.php?page=appointdash-customers&action=edit&id=' . $customer_id ) );
		exit;
	}

	private function handle_send_password_email(): void {
		if ( ! current_user_can( 'appointdash_manage_customers' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'appointdash' ) );
		}

		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		check_admin_referer( 'appointdash_send_password_email_' . $id );

		$result = $this->service->send_wp_password_reset_email( $id );
		if ( ! $result['success'] ) {
			$this->store_errors( $result['errors'] ?? array( __( 'Unable to send the password email.', 'appointdash' ) ) );
		} else {
			$this->store_notice( 'password_email' );
		}

		wp_safe_redirect( admin_url( 'admin.php?page=appointdash-customers&action=edit&id=' . $id ) );
		exit;
	}

	private function handle_delete(): void {
		if ( ! current_user_can( 'appointdash_manage_customers' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'appointdash' ) );
		}

		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		check_admin_referer( 'appointdash_delete_customer_' . $id );

		$result = $this->service->admin_delete( $id );
		if ( ! $result['success'] ) {
			$this->store_errors( $result['errors'] ?? array( __( 'Unable to delete customer.', 'appointdash' ) ) );
			wp_safe_redirect( admin_url( 'admin.php?page=appointdash-customers' ) );
			exit;
		}

		$this->store_notice( 'deleted' );
		wp_safe_redirect( admin_url( 'admin.php?page=appointdash-customers' ) );
		exit;
	}

	private function store_notice( string $code ): void {
		set_transient( 'appointdash_customer_notice_' . get_current_user_id(), $code, 30 );
	}

	/**
	 * @param string[] $errors Error messages.
	 */
	private function store_errors( array $errors ): void {
		set_transient( 'appointdash_customer_errors_' . get_current_user_id(), $errors, 30 );
	}

	private function get_notice(): string {
		$code = get_transient( 'appointdash_customer_notice_' . get_current_user_id() );
		delete_transient( 'appointdash_customer_notice_' . get_current_user_id() );

		$messages = array(
			'created'          => __( 'Customer created.', 'appointdash' ),
			'created_email'    => __( 'Customer created. An account setup email was sent so they can choose a password.', 'appointdash' ),
			'updated'          => __( 'Customer updated.', 'appointdash' ),
			'deleted'          => __( 'Customer and related bookings deleted.', 'appointdash' ),
			'password_email' => __( 'Password reset email sent via WordPress.', 'appointdash' ),
		);

		return $messages[ $code ] ?? '';
	}

	/**
	 * @return string[]
	 */
	private function get_errors(): array {
		$errors = get_transient( 'appointdash_customer_errors_' . get_current_user_id() );
		delete_transient( 'appointdash_customer_errors_' . get_current_user_id() );
		return is_array( $errors ) ? $errors : array();
	}
}
