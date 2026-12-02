<?php
/**
 * Admin bookings management page.
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Admin\Pages;

use AmtekBooking\Admin\View;
use AmtekBooking\Core\Capabilities;
use AmtekBooking\Database\Repositories\BookingRepository;
use AmtekBooking\Database\Repositories\BookingStatusLogRepository;
use AmtekBooking\Database\Repositories\CustomerRepository;
use AmtekBooking\Database\Repositories\CustomerTagRepository;
use AmtekBooking\Database\Repositories\LocationRepository;
use AmtekBooking\Database\Repositories\ServiceRepository;
use AmtekBooking\Database\Repositories\SettingsRepository;
use AmtekBooking\Database\Repositories\StaffRepository;
use AmtekBooking\Database\Repositories\PaymentRepository;
use AmtekBooking\Domain\Availability\AvailabilityService;
use AmtekBooking\Domain\Booking\BookingService;
use AmtekBooking\Domain\Customer\CustomerService;
use AmtekBooking\Domain\Payment\Gateways\ManualGateway;
use AmtekBooking\Domain\Payment\PaymentGatewayRegistry;
use AmtekBooking\Domain\Payment\PaymentService;
use AmtekBooking\Support\BookingFeatures;
use AmtekBooking\Support\DateTime as DateTimeHelper;
use AmtekBooking\Support\Sanitizer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class BookingsPage {

	private BookingRepository $bookings;
	private SettingsRepository $settings;

	public function __construct() {
		$this->bookings = new BookingRepository();
		$this->settings = new SettingsRepository();
	}

	public function register_handlers(): void {
		add_action( 'admin_init', array( $this, 'handle_actions' ) );
	}



	public function handle_actions(): void {
		if ( ! isset( $_GET['page'] ) || 'appointdash-bookings' !== $_GET['page'] ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}

		if ( ! $this->can_access() ) {
			return;
		}

		if ( isset( $_POST['appointdash_booking_action'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			check_admin_referer( 'appointdash_booking_action', 'appointdash_booking_nonce' );
			$this->process_post_action();
		}
	}

	private function process_post_action(): void {
		check_admin_referer( 'appointdash_booking_action', 'appointdash_booking_nonce' );

		$action     = sanitize_text_field( wp_unslash( $_POST['appointdash_booking_action'] ?? '' ) );
		$booking_id = absint( $_POST['booking_id'] ?? 0 );
		$service    = BookingService::make();
		$list_url   = $this->list_redirect_url();

		switch ( $action ) {
			default:
				/**
				 * Handle a booking action this plugin does not implement.
				 *
				 * An add-on returns an array with `code`, `error`, `custom` and
				 * optionally `redirect`; anything else is ignored.
				 *
				 * @param array<string,mixed>|null $outcome    Null if unhandled.
				 * @param string                   $action     Requested action.
				 * @param int                      $booking_id Booking ID.
				 */
				$outcome = apply_filters( 'appointdash_booking_action_result', null, $action, $booking_id );
				if ( is_array( $outcome ) ) {
					$this->store_notice(
						(string) ( $outcome['code'] ?? 'error' ),
						(string) ( $outcome['error'] ?? '' ),
						(string) ( $outcome['custom'] ?? '' )
					);
					if ( ! empty( $outcome['redirect'] ) ) {
						wp_safe_redirect( (string) $outcome['redirect'] );
						exit;
					}
				}
				break;

			case 'approve':
				$this->assert_can_lifecycle( $booking_id );
				$result = $service->approve( $booking_id, get_current_user_id() );
				$this->store_notice( $result['success'] ? 'approved' : 'error', $result['errors'][0] ?? '' );
				break;

			case 'reject':
				$this->assert_can_lifecycle( $booking_id );
				$result = $service->reject( $booking_id, get_current_user_id(), sanitize_text_field( wp_unslash( $_POST['reject_note'] ?? '' ) ) );
				if ( $result['success'] ) {
					$this->store_notice( 'rejected' );
					wp_safe_redirect( admin_url( 'admin.php?page=appointdash-bookings&view=rejected' ) );
					exit;
				}
				$this->store_notice( 'error', $result['errors'][0] ?? '' );
				break;

			case 'delete':
				if ( ! current_user_can( 'appointdash_manage_bookings' ) ) {
					wp_die( esc_html__( 'Permission denied.', 'appointdash' ) );
				}
				$result = $service->archive( $booking_id, get_current_user_id() );
				$this->store_notice( $result['success'] ? 'archived' : 'error', $result['errors'][0] ?? '' );
				wp_safe_redirect( $list_url );
				exit;

			case 'bulk_approve':
				if ( ! current_user_can( 'appointdash_manage_bookings' ) ) {
					wp_die( esc_html__( 'Permission denied.', 'appointdash' ) );
				}
				$ids             = $this->posted_booking_ids();
				$approved        = 0;
				$not_applicable  = 0;
				$slot_unavailable = 0;
				foreach ( $ids as $id ) {
					$booking = $this->bookings->find( $id );
					if ( ! $booking || 'pending' !== $booking->status ) {
						++$not_applicable;
						continue;
					}
					$result = $service->approve( $id, get_current_user_id() );
					if ( $result['success'] ) {
						++$approved;
					} else {
						++$slot_unavailable;
					}
				}
				$this->store_notice( 'bulk_approve', '', $this->format_bulk_approve_notice( $approved, $not_applicable, $slot_unavailable ) );
				wp_safe_redirect( $list_url );
				exit;

			case 'bulk_delete':
				if ( ! current_user_can( 'appointdash_manage_bookings' ) ) {
					wp_die( esc_html__( 'Permission denied.', 'appointdash' ) );
				}
				$ids      = $this->posted_booking_ids();
				$archived = 0;
				$failed   = 0;
				foreach ( $ids as $id ) {
					$result = $service->archive( $id, get_current_user_id() );
					if ( $result['success'] ) {
						++$archived;
					} else {
						++$failed;
					}
				}
				$this->store_notice( 'bulk_archive', '', $this->format_bulk_archive_notice( $archived, $failed ) );
				wp_safe_redirect( $list_url );
				exit;

			case 'approve_reschedule':
				$this->assert_can_lifecycle( $booking_id );
				$result = $service->approve_reschedule( $booking_id, get_current_user_id() );
				$this->store_notice( $result['success'] ? 'reschedule_approved' : 'error', $result['errors'][0] ?? '' );
				break;

			case 'reject_reschedule':
				$this->assert_can_lifecycle( $booking_id );
				$result = $service->reject_reschedule( $booking_id, get_current_user_id() );
				$this->store_notice( $result['success'] ? 'reschedule_rejected' : 'error', $result['errors'][0] ?? '' );
				break;

			case 'cancel':
				$this->assert_can_lifecycle( $booking_id );
				$result = $service->cancel( $booking_id, get_current_user_id(), sanitize_text_field( wp_unslash( $_POST['cancel_reason'] ?? '' ) ) );
				if ( $result['success'] ) {
					$this->store_notice( 'cancelled' );
					wp_safe_redirect( admin_url( 'admin.php?page=appointdash-bookings&view=cancelled' ) );
					exit;
				}
				$this->store_notice( 'error', $result['errors'][0] ?? '' );
				break;

			case 'create':
				if ( ! current_user_can( 'appointdash_manage_bookings' ) ) {
					wp_die( esc_html__( 'Permission denied.', 'appointdash' ) );
				}
				$result = $service->create( $this->booking_form_data() );
				if ( $result['success'] ) {
					$this->clear_sticky_form();
					$this->store_notice( 'created' );
					wp_safe_redirect( admin_url( 'admin.php?page=appointdash-bookings&action=view&id=' . (int) $result['booking_id'] ) );
					exit;
				}
				$this->store_sticky_form();
				$this->store_notice( 'error', $result['errors'][0] ?? '' );
				wp_safe_redirect( admin_url( 'admin.php?page=appointdash-bookings&action=new' ) );
				exit;

			case 'update':
				$this->assert_can_lifecycle( $booking_id );
				$data  = $this->booking_form_data();
				$result = $service->update_basic( $booking_id, $data );
				if ( $result['success'] ) {
					$this->clear_sticky_form();
					$message = '';
					if ( ! empty( $result['warnings'] ) ) {
						$message = trim( $message . ' ' . implode( ' ', $result['warnings'] ) );
					}
					$this->store_notice( 'updated', '', $message );
				} else {
					$this->store_sticky_form();
					$this->store_notice( 'error', $result['errors'][0] ?? '' );
					$redirect = admin_url( 'admin.php?page=appointdash-bookings&action=edit&id=' . $booking_id );
					wp_safe_redirect( $redirect );
					exit;
				}
				break;


			case 'mark_paid':
				if ( ! current_user_can( 'appointdash_manage_bookings' ) ) {
					wp_die( esc_html__( 'Permission denied.', 'appointdash' ) );
				}
				$this->mark_paid( $booking_id );
				break;

			case 'mark_refunded':
				if ( ! current_user_can( 'appointdash_manage_bookings' ) ) {
					wp_die( esc_html__( 'Permission denied.', 'appointdash' ) );
				}
				$this->mark_refunded( $booking_id );
				break;

			case 'create_payment_link':
				if ( ! current_user_can( 'appointdash_manage_bookings' ) ) {
					wp_die( esc_html__( 'Permission denied.', 'appointdash' ) );
				}
				$this->create_payment_link( $booking_id );
				break;

			case 'refund_payment':
				if ( ! current_user_can( 'appointdash_manage_bookings' ) ) {
					wp_die( esc_html__( 'Permission denied.', 'appointdash' ) );
				}
				$refund_raw = isset( $_POST['refund_amount'] )
					? sanitize_text_field( wp_unslash( (string) $_POST['refund_amount'] ) )
					: '';
				$this->refund_payment(
					$booking_id,
					absint( wp_unslash( $_POST['payment_id'] ?? 0 ) ),
					'' !== $refund_raw ? (float) Sanitizer::decimal( $refund_raw ) : null
				);
				break;

		}

		wp_safe_redirect( admin_url( 'admin.php?page=appointdash-bookings' . ( $booking_id ? '&action=view&id=' . $booking_id : '' ) ) );
		exit;
	}

	/**
	 * Admin "create payment link": hands the customer a hosted payment page
	 * instead of a gateway-specific link. The customer picks a gateway there
	 * when more than one is enabled, and the resulting checkout redirects
	 * back through PaymentReturnController, so the booking's paid status updates on return
	 * whether or not a webhook is configured.
	 */
	private function create_payment_link( int $booking_id ): void {

		$booking = $this->bookings->find( $booking_id );
		if ( ! $booking ) {
			$this->store_notice( 'error', __( 'Booking not found.', 'appointdash' ) );
			return;
		}

		$payment_service = PaymentService::make();

		if ( $payment_service->remaining_balance( $booking_id ) <= 0.01 ) {
			$this->store_notice( 'error', __( 'This booking has no outstanding balance.', 'appointdash' ) );
			return;
		}

		if ( empty( $payment_service->available_online_gateways() ) ) {
			$this->store_notice( 'error', __( 'Could not create a payment link. Enable an online gateway in Settings → Payments.', 'appointdash' ) );
			return;
		}

		$link = home_url( '/?appointdash_pay=' . rawurlencode( (string) $booking->public_uuid ) );

		set_transient( 'appointdash_bookings_payment_link_' . get_current_user_id(), $link, 5 * MINUTE_IN_SECONDS );
		$this->store_notice( 'payment_updated', '', __( 'Payment link created — copy or open it below.', 'appointdash' ) );
	}

	/**
	 * Gateway refund for a specific payment row, via PaymentService.
	 */
	private function refund_payment( int $booking_id, int $payment_id, ?float $amount ): void {
		$booking = $this->bookings->find( $booking_id );
		if ( ! $booking ) {
			$this->store_notice( 'error', __( 'Booking not found.', 'appointdash' ) );
			return;
		}

		$payments = new PaymentRepository();
		$payment  = $payments->find( $payment_id );
		if ( ! $payment || (int) $payment->booking_id !== $booking_id ) {
			$this->store_notice( 'error', __( 'Payment not found.', 'appointdash' ) );
			return;
		}

		$gateway_id      = (string) $payment->gateway;
		$blocked         = array( 'manual' );
		$blocked_message = __( 'Use Mark as refunded for manual payments.', 'appointdash' );
		if ( in_array( $gateway_id, $blocked, true ) ) {
			$this->store_notice( 'error', $blocked_message );
			return;
		}


		try {
			( new PaymentService( $payments, $this->bookings ) )->refund(
				$gateway_id,
				$payment_id,
				$amount,
				array( 'created_by' => get_current_user_id() )
			);
		} catch ( \Throwable $e ) {
			$this->store_notice( 'error', $e->getMessage() );
			return;
		}

		( new BookingStatusLogRepository() )->log(
			$booking_id,
			(string) $booking->status,
			(string) $booking->status,
			get_current_user_id(),
			__( 'Payment refunded via gateway.', 'appointdash' )
		);

		$this->store_notice( 'payment_updated', '', __( 'Refund submitted.', 'appointdash' ) );
	}

	/**
	 * Admin "mark as paid": records a manual payment for the full booking price
	 * and captures it immediately. No gateway API call — a local status/ledger update only.
	 */
	private function mark_paid( int $booking_id ): void {
		$booking = $this->bookings->find( $booking_id );
		if ( ! $booking ) {
			$this->store_notice( 'error', __( 'Booking not found.', 'appointdash' ) );
			return;
		}

		$payments = new PaymentRepository();
		$due      = (float) ( $booking->price_amount ?? 0 ) - $payments->paid_total( $booking_id ) + $payments->refunded_total( $booking_id );

		if ( $due <= 0.0 ) {
			$this->store_notice( 'error', __( 'This booking has no outstanding balance to mark as paid.', 'appointdash' ) );
			return;
		}

		$gateway = new ManualGateway( $payments );
		$result  = $gateway->create_checkout(
			array(
				'booking_id' => $booking_id,
				'amount'     => $due,
				'currency'   => (string) ( $booking->price_currency ?? 'USD' ),
				'type'       => 'payment',
				'created_by' => get_current_user_id(),
			)
		);
		$gateway->capture( (int) $result['payment_id'] );

		( new PaymentService( $payments ) )->sync_booking_status( $booking_id );

		( new BookingStatusLogRepository() )->log(
			$booking_id,
			(string) $booking->status,
			(string) $booking->status,
			get_current_user_id(),
			__( 'Payment marked as paid (manual).', 'appointdash' )
		);

		$this->store_notice( 'payment_updated', '', __( 'Booking marked as paid.', 'appointdash' ) );
	}

	/**
	 * Admin "mark as refunded": flips the most recent succeeded payment to refunded
	 * regardless of which gateway collected it. No gateway API call fires.
	 */
	private function mark_refunded( int $booking_id ): void {
		$booking = $this->bookings->find( $booking_id );
		if ( ! $booking ) {
			$this->store_notice( 'error', __( 'Booking not found.', 'appointdash' ) );
			return;
		}

		$payments      = new PaymentRepository();
		$paid_payment  = null;
		foreach ( array_reverse( $payments->for_booking( $booking_id ) ) as $row ) {
			if ( 'succeeded' === (string) $row->status && 'refund' !== (string) $row->type ) {
				$paid_payment = $row;
				break;
			}
		}

		if ( ! $paid_payment ) {
			$this->store_notice( 'error', __( 'No paid payment found on this booking to refund.', 'appointdash' ) );
			return;
		}

		( new ManualGateway( $payments ) )->refund( (int) $paid_payment->id, null, array( 'created_by' => get_current_user_id() ) );

		( new PaymentService( $payments ) )->sync_booking_status( $booking_id );

		( new BookingStatusLogRepository() )->log(
			$booking_id,
			(string) $booking->status,
			(string) $booking->status,
			get_current_user_id(),
			__( 'Payment marked as refunded (manual).', 'appointdash' )
		);

		$this->store_notice( 'payment_updated', '', __( 'Booking marked as refunded.', 'appointdash' ) );
	}

	/**
	 * @return int[]
	 */
	private function posted_booking_ids(): array {
		check_admin_referer( 'appointdash_booking_action', 'appointdash_booking_nonce' );

		if ( ! isset( $_POST['booking_ids'] ) || ! is_array( $_POST['booking_ids'] ) ) {
			return array();
		}

		$ids = array_map( 'absint', wp_unslash( $_POST['booking_ids'] ) );
		$ids = array_filter( $ids );

		return array_values( array_unique( $ids ) );
	}

	/**
	 * List URL after archive/bulk actions — stay on the same tab when possible.
	 */
	private function list_redirect_url(): string {
		check_admin_referer( 'appointdash_booking_action', 'appointdash_booking_nonce' );

		$view = sanitize_text_field( wp_unslash( $_POST['appointdash_return_view'] ?? '' ) );
		if ( in_array( $view, array( 'past', 'rejected', 'cancelled', 'archived' ), true ) ) {
			return admin_url( 'admin.php?page=appointdash-bookings&view=' . $view );
		}

		return admin_url( 'admin.php?page=appointdash-bookings' );
	}

	private function format_bulk_approve_notice( int $approved, int $not_applicable, int $slot_unavailable ): string {
		$parts = array();

		if ( $approved > 0 ) {
			$parts[] = sprintf(
				/* translators: %d: count */
				_n( '%d approved', '%d approved', $approved, 'appointdash' ),
				$approved
			);
		}

		if ( $not_applicable > 0 ) {
			$parts[] = sprintf(
				/* translators: %d: count */
				_n( '%d booking not applicable', '%d bookings not applicable', $not_applicable, 'appointdash' ),
				$not_applicable
			);
		}

		if ( $slot_unavailable > 0 ) {
			$parts[] = sprintf(
				/* translators: %d: count */
				_n( '%d not approved (slot unavailable)', '%d not approved (slot unavailable)', $slot_unavailable, 'appointdash' ),
				$slot_unavailable
			);
		}

		if ( empty( $parts ) ) {
			return __( 'No bookings were processed.', 'appointdash' );
		}

		return implode( ', ', $parts ) . '.';
	}

	private function format_bulk_archive_notice( int $archived, int $failed ): string {
		$parts = array();

		if ( $archived > 0 ) {
			$parts[] = sprintf(
				/* translators: %d: count */
				_n( '%d archived', '%d archived', $archived, 'appointdash' ),
				$archived
			);
		}

		if ( $failed > 0 ) {
			$parts[] = sprintf(
				/* translators: %d: count */
				_n( '%d could not be archived', '%d could not be archived', $failed, 'appointdash' ),
				$failed
			);
		}

		if ( empty( $parts ) ) {
			return __( 'No bookings were processed.', 'appointdash' );
		}

		return implode( ', ', $parts ) . '.';
	}

	public function render(): void {
		if ( ! $this->can_access() ) {
			wp_die( esc_html__( 'You do not have permission to view bookings.', 'appointdash' ) );
		}

		$action = isset( $_GET['action'] ) ? sanitize_text_field( wp_unslash( $_GET['action'] ) ) : 'list'; // phpcs:ignore WordPress.Security.NonceVerification

		if ( 'new' === $action && current_user_can( 'appointdash_manage_bookings' ) ) {
			$this->render_form();
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		if ( 'edit' === $action && isset( $_GET['id'] ) ) {
			$edit_id = absint( $_GET['id'] );
			$edit_booking = $this->bookings->find( $edit_id );
			if ( $edit_booking && $this->can_lifecycle_booking( $edit_booking ) ) {
				$this->render_form( $edit_id );
				return;
			}
			wp_die( esc_html__( 'Permission denied.', 'appointdash' ) );
		}

		if ( 'view' === $action && isset( $_GET['id'] ) ) {
			$this->render_detail( absint( $_GET['id'] ) );
			return;
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$this->render_list();
	}

	private function render_list(): void {
		$view   = isset( $_GET['view'] ) ? sanitize_text_field( wp_unslash( $_GET['view'] ) ) : 'active'; // phpcs:ignore WordPress.Security.NonceVerification
		$status = isset( $_GET['status'] ) ? sanitize_text_field( wp_unslash( $_GET['status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification

		// Legacy dashboard/filter links used status=* on the Active list.
		if ( 'active' === $view || '' === $view ) {
			if ( 'cancelled' === $status ) {
				$view   = 'cancelled';
				$status = '';
			} elseif ( 'rejected' === $status ) {
				$view   = 'rejected';
				$status = '';
			} elseif ( 'archived' === $status ) {
				$view   = 'archived';
				$status = '';
			}
		}

		if ( ! in_array( $view, array( 'active', 'past', 'rejected', 'cancelled', 'archived' ), true ) ) {
			$view = 'active';
		}

		$filters = array(
			'status'               => $status,
			'staff_id'             => isset( $_GET['staff_id'] ) ? absint( $_GET['staff_id'] ) : 0, // phpcs:ignore WordPress.Security.NonceVerification
			'service_id'           => isset( $_GET['service_id'] ) ? absint( $_GET['service_id'] ) : 0, // phpcs:ignore WordPress.Security.NonceVerification
			'location_id'          => isset( $_GET['location_id'] ) ? absint( $_GET['location_id'] ) : 0, // phpcs:ignore WordPress.Security.NonceVerification
			'customer_id'          => isset( $_GET['customer_id'] ) ? absint( $_GET['customer_id'] ) : 0, // phpcs:ignore WordPress.Security.NonceVerification
			'date_from'            => isset( $_GET['date_from'] ) ? sanitize_text_field( wp_unslash( $_GET['date_from'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification
			'date_to'              => isset( $_GET['date_to'] ) ? sanitize_text_field( wp_unslash( $_GET['date_to'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification
			'reschedule_requested' => isset( $_GET['reschedule_requested'] ) && '1' === sanitize_text_field( wp_unslash( (string) $_GET['reschedule_requested'] ) ), // phpcs:ignore WordPress.Security.NonceVerification
			'timezone'             => $this->settings->get( 'default_timezone', 'UTC' ),
			'view'                 => $view,
		);

		$own_scope = Capabilities::own_booking_scope();
		if ( ! empty( $own_scope['staff_id'] ) ) {
			$filters['staff_id'] = (int) $own_scope['staff_id'];
		}

		$query_filters = $filters;
		unset( $query_filters['view'] );

		if ( 'archived' === $view ) {
			$query_filters['status'] = 'archived';
		} elseif ( 'cancelled' === $view ) {
			$query_filters['status'] = 'cancelled';
		} elseif ( 'rejected' === $view ) {
			$query_filters['status'] = 'rejected';
		} elseif ( 'past' === $view ) {
			if ( in_array( (string) ( $query_filters['status'] ?? '' ), array( 'archived', 'cancelled', 'rejected' ), true ) ) {
				$query_filters['status'] = '';
			}
			if ( empty( $query_filters['status'] ) ) {
				unset( $query_filters['status'] );
				$query_filters['exclude_archived']  = true;
				$query_filters['exclude_cancelled'] = true;
				$query_filters['exclude_rejected']  = true;
			}
			$query_filters['past_only'] = true;
			$query_filters['order']     = 'desc';
		} else {
			if ( in_array( (string) ( $query_filters['status'] ?? '' ), array( 'archived', 'cancelled', 'rejected' ), true ) ) {
				$query_filters['status'] = '';
			}
			if ( empty( $query_filters['status'] ) ) {
				unset( $query_filters['status'] );
				$query_filters['exclude_archived']  = true;
				$query_filters['exclude_cancelled'] = true;
				$query_filters['exclude_rejected']  = true;
			}
			// Default Active = upcoming only. Dashboard Today/Week (date filters) and
			// Pending need to include matching past rows so metric clicks stay accurate.
			$has_date_filter = ! empty( $query_filters['date_from'] ) || ! empty( $query_filters['date_to'] );
			$status_filter   = (string) ( $query_filters['status'] ?? '' );
			if ( ! $has_date_filter && 'pending' !== $status_filter ) {
				$query_filters['upcoming_only'] = true;
			}
		}

		if ( empty( $query_filters['reschedule_requested'] ) ) {
			unset( $query_filters['reschedule_requested'] );
		}

		$per_page = 20;
		$page     = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification
		$filtered = array_filter( $query_filters );
		$total    = $this->bookings->count_filtered( $filtered );
		$pages    = max( 1, (int) ceil( $total / $per_page ) );
		if ( $page > $pages ) {
			$page = $pages;
		}

		$bookings      = $this->bookings->search_and_filter(
			array_merge(
				$filtered,
				array(
					'per_page' => $per_page,
					'page'     => $page,
				)
			)
		);
		$services      = new ServiceRepository();
		$staff_repo    = new StaffRepository();
		$location_repo = new LocationRepository();
		$customers     = new CustomerRepository();
		$tz            = $this->settings->get( 'default_timezone', 'UTC' );

		$rows = array();
		foreach ( $bookings as $booking ) {
			$service  = $services->find( (int) $booking->service_id );
			$staff    = $staff_repo->find( (int) $booking->staff_id );
			$customer = $customers->find( (int) $booking->customer_id );

			$rows[] = array(
				'booking'        => $booking,
				'service_name'   => $service ? $service->name : '—',
				'staff_name'     => $staff ? $staff->display_name : '—',
				'customer_name'  => CustomerService::format_display_name( $customer ),
				'customer_phone' => $customer && ! empty( $customer->phone ) ? (string) $customer->phone : '—',
				'date_time'      => DateTimeHelper::format_local_datetime( $booking->starts_at_utc, $tz ),
			);
		}

		$notice        = $this->get_notice();
		$all_staff     = $staff_repo->search_and_filter( array( 'status' => 'active' ) );
		$all_services  = $services->search_and_filter( array( 'status' => 'active' ) );
		$all_locations = $location_repo->search_and_filter( array( 'status' => 'active' ) );
		$all_customers = $customers->all( 'first_name ASC' );

		$pagination_args = array(
			'page' => 'appointdash-bookings',
		);
		if ( in_array( $view, array( 'past', 'rejected', 'archived', 'cancelled' ), true ) ) {
			$pagination_args['view'] = $view;
		}
		foreach ( array( 'status', 'staff_id', 'service_id', 'location_id', 'customer_id', 'date_from', 'date_to' ) as $key ) {
			if ( ! empty( $filters[ $key ] ) ) {
				$pagination_args[ $key ] = $filters[ $key ];
			}
		}
		if ( ! empty( $filters['reschedule_requested'] ) ) {
			$pagination_args['reschedule_requested'] = '1';
		}

		View::render(
			'bookings/list',
			array(
				'rows'          => $rows,
				'filters'       => $filters,
				'view'          => $view,
				'all_staff'     => $all_staff,
				'all_services'  => $all_services,
				'all_locations' => $all_locations,
				'all_customers' => $all_customers,
				'relation_maps' => $this->build_relation_maps( $all_locations, $all_staff, $location_repo, $staff_repo ),
				'notice'        => $notice['message'],
				'can_manage'    => current_user_can( 'appointdash_manage_bookings' ),
				'can_lifecycle' => current_user_can( 'appointdash_manage_bookings' ) || current_user_can( 'appointdash_manage_own_bookings' ),
				'pagination'    => array(
					'total'       => $total,
					'per_page'    => $per_page,
					'page'        => $page,
					'total_pages' => $pages,
					'base_args'   => $pagination_args,
				),
			)
		);
	}

	private function render_form( int $booking_id = 0 ): void {
		$booking = $booking_id > 0 ? $this->bookings->find( $booking_id ) : null;
		if ( $booking_id > 0 && ! $booking ) {
			wp_die( esc_html__( 'Booking not found.', 'appointdash' ) );
		}
		$service_repo  = new ServiceRepository();
		$staff_repo    = new StaffRepository();
		$location_repo = new LocationRepository();
		$services      = $service_repo->search_and_filter( array( 'status' => 'active' ) );
		$staff         = $staff_repo->search_and_filter( array( 'status' => 'active' ) );
		$locations     = $location_repo->search_and_filter( array( 'status' => 'active' ) );
		$customers     = ( new CustomerRepository() )->all( 'id DESC' );
		$timezone      = (string) $this->settings->get( 'default_timezone', 'UTC' );
		$notice        = $this->get_notice();
		$sticky        = $this->get_sticky_form();
		$local_start   = $booking ? DateTimeHelper::utc_to_local( (string) $booking->starts_at_utc, $timezone ) : '';
		$local_date    = $local_start ? substr( $local_start, 0, 10 ) : '';
		$local_time    = $local_start ? substr( $local_start, 11, 5 ) : '';

		if ( $sticky ) {
			$booking = $this->apply_sticky_to_booking( $booking, $sticky );
			$local_date = (string) ( $sticky['booking_date'] ?? $local_date );
			$local_time = (string) ( $sticky['booking_time'] ?? $local_time );
		}

		View::render(
			'bookings/form',
			array(
				'booking'            => $booking,
				'services'           => $services,
				'staff_members'      => $staff,
				'locations'          => $locations,
				'customers'          => $customers,
				'timezone'           => $timezone,
				'local_date'         => $local_date,
				'local_time'         => $local_time,
				'notice'             => $notice['message'],
				'notice_type'        => $notice['type'],
				'relation_maps'      => $this->build_relation_maps( $locations, $staff, $location_repo, $staff_repo ),
			)
		);
	}

	/**
	 * @param object[] $locations Locations.
	 * @param object[] $staff     Staff rows.
	 * @return array{location_staff:array<string,int[]>,location_services:array<string,int[]>,staff_services:array<string,int[]>}
	 */
	private function build_relation_maps( array $locations, array $staff, LocationRepository $location_repo, StaffRepository $staff_repo ): array {
		$location_staff    = array();
		$location_services = array();
		$staff_services    = array();

		foreach ( $locations as $location ) {
			$id                       = (string) (int) $location->id;
			$location_staff[ $id ]    = $location_repo->get_staff_ids( (int) $location->id );
			$location_services[ $id ] = $location_repo->get_service_ids( (int) $location->id );
		}

		foreach ( $staff as $member ) {
			$id                    = (string) (int) $member->id;
			$staff_services[ $id ] = $staff_repo->get_service_ids( (int) $member->id );
		}

		return array(
			'location_staff'    => $location_staff,
			'location_services' => $location_services,
			'staff_services'    => $staff_services,
		);
	}

	private function render_detail( int $booking_id ): void {
		$booking = $this->bookings->find( $booking_id );
		if ( ! $booking || ! $this->can_view_booking( $booking ) ) {
			wp_die( esc_html__( 'Booking not found.', 'appointdash' ) );
		}

		$service  = ( new ServiceRepository() )->find( (int) $booking->service_id );
		$staff    = ( new StaffRepository() )->find( (int) $booking->staff_id );
		$customer = ( new CustomerRepository() )->find( (int) $booking->customer_id );
		$customer_tags = $customer
			? ( new CustomerTagRepository() )->get_tags_for_customer( (int) $customer->id )
			: array();
		$log      = ( new BookingStatusLogRepository() )->get_for_booking( $booking_id );
		$tz       = $this->settings->get( 'default_timezone', 'UTC' );
		$notice   = $this->get_notice();
		$reschedule_requested_at = '';
		$proposed_date_time      = '';
		if ( ! empty( $booking->reschedule_requested_at_utc ) ) {
			$reschedule_requested_at = DateTimeHelper::format_local_datetime(
				(string) $booking->reschedule_requested_at_utc,
				$tz
			);
		}
		if ( ! empty( $booking->proposed_starts_at_utc ) ) {
			$proposed_date_time = DateTimeHelper::format_local_datetime(
				(string) $booking->proposed_starts_at_utc,
				$tz
			);
		}

		$series           = null;
		$series_bookings  = array();
		$series_pending   = 0;
		$series_cancellable = 0;

		// Group slot roster: every attendee sharing this exact service / staff / time.
		$group_capacity = $service ? ( new AvailabilityService() )->capacity_for( $service ) : 1;
		$group_roster   = array();
		$group_taken    = 0;
		if ( $group_capacity > 1 ) {
			$customer_repo = new CustomerRepository();
			foreach (
				$this->bookings->get_group_slot_bookings(
					(int) $booking->service_id,
					(int) $booking->staff_id,
					(string) $booking->starts_at_utc,
					(string) $booking->ends_at_utc
				) as $attendee
			) {
				$seats        = max( 1, (int) ( $attendee->seats ?? 1 ) );
				$group_taken += $seats;

				$group_roster[] = array(
					'booking'  => $attendee,
					'customer' => $customer_repo->find( (int) $attendee->customer_id ),
					'seats'    => $seats,
				);
			}
		}

		$google_map            = null;
		$google_connected      = false;
		$payment_service    = PaymentService::make();
		$payment_repo       = new PaymentRepository();

		// Best-effort reconciliation: ask the gateway directly for any payment still
		// "pending" here, instead of only ever finding out via the customer's redirect-back
		// or a webhook. Covers the case where the customer closed the tab, hit back, or the
		// redirect otherwise never fired. capture() is safe to call again on an already-settled payment.
		$reconcile_gateways = array( 'stripe' );
		foreach ( $payment_repo->for_booking( $booking_id ) as $pending ) {
			if ( 'pending' === (string) $pending->status && in_array( (string) $pending->gateway, $reconcile_gateways, true ) ) {
				try {
					$payment_service->capture( (string) $pending->gateway, (int) $pending->id );
				} catch ( \Throwable $e ) {
					unset( $e ); // Gateway unreachable/misconfigured — leave it pending, not fatal to the page.
				}
			}
		}

		$payments           = $payment_repo->for_booking( $booking_id );
		$paid_total         = $payment_repo->paid_total( $booking_id );
		$refunded_total     = $payment_repo->refunded_total( $booking_id );

		$payment_link = get_transient( 'appointdash_bookings_payment_link_' . get_current_user_id() );
		delete_transient( 'appointdash_bookings_payment_link_' . get_current_user_id() );

		$available_gateways = array();
		foreach ( $payment_service->available_online_gateways() as $gw ) {
			$available_gateways[ $gw['id'] ] = $gw['label'];
		}

		$copied_label = wp_json_encode( __( 'Copied!', 'appointdash' ) );
		wp_add_inline_script(
			'appointdash-admin',
			'(function(){var btn=document.querySelector(".appointdash-copy-payment-link");if(!btn){return;}btn.addEventListener("click",function(){var input=document.getElementById(btn.getAttribute("data-copy-target"));if(!input){return;}var restore=btn.textContent;var done=function(){btn.textContent=' . $copied_label . ';setTimeout(function(){btn.textContent=restore;},1500);};if(navigator.clipboard&&window.isSecureContext){navigator.clipboard.writeText(input.value).then(done);}else{input.select();document.execCommand("copy");done();}});})();'
		);

		View::render(
			'bookings/detail',
			array(
				'payments'                  => $payments,
				'paid_total'                => $paid_total,
				'refunded_total'            => $refunded_total,
				'remaining_balance'         => $payment_service->remaining_balance( $booking_id ),
				'payment_link'              => is_string( $payment_link ) ? $payment_link : '',
				'available_gateways'        => $available_gateways,
				'booking'                   => $booking,
				'service'                   => $service,
				'staff'                     => $staff,
				'customer'                  => $customer,
				'customer_tags'             => $customer_tags,
				'status_log'                => $log,
				'date_time'                 => DateTimeHelper::format_local_datetime( $booking->starts_at_utc, $tz ),
				'reschedule_requested_at'   => $reschedule_requested_at,
				'proposed_date_time'        => $proposed_date_time,
				'notice'                    => $notice['message'],
				'can_manage'                => current_user_can( 'appointdash_manage_bookings' ),
				'can_lifecycle'             => $this->can_lifecycle_booking( $booking ),
				'series'                    => $series,
				'series_bookings'           => $series_bookings,
				'series_pending'            => $series_pending,
				'series_cancellable'        => $series_cancellable,
				'timezone'                  => $tz,
				'google_map'                => $google_map,
				'google_connected'          => $google_connected,
				'group_capacity'            => $group_capacity,
				'group_roster'              => $group_roster,
				'group_seats_taken'         => $group_taken,
				'group_seats_left'          => max( 0, $group_capacity - $group_taken ),
			)
		);
	}

	private function can_access(): bool {
		return current_user_can( 'appointdash_manage_bookings' ) || current_user_can( 'appointdash_view_own_bookings' );
	}

	private function can_view_booking( object $booking ): bool {
		if ( current_user_can( 'appointdash_manage_bookings' ) ) {
			return true;
		}
		$staff_id = Capabilities::current_staff_id();
		return null !== $staff_id && (int) $booking->staff_id === $staff_id;
	}

	/**
	 * Confirm / cancel / reschedule (and edit) for managers or the assigned agent.
	 */
	private function can_lifecycle_booking( object $booking ): bool {
		if ( current_user_can( 'appointdash_manage_bookings' ) ) {
			return true;
		}

		return current_user_can( 'appointdash_manage_own_bookings' ) && $this->can_view_booking( $booking );
	}

	/**
	 * @param int $booking_id Booking ID for the action.
	 */
	private function assert_can_lifecycle( int $booking_id ): void {
		if ( current_user_can( 'appointdash_manage_bookings' ) ) {
			return;
		}

		$booking = $this->bookings->find( $booking_id );
		if ( $booking && $this->can_lifecycle_booking( $booking ) ) {
			return;
		}

		wp_die( esc_html__( 'Permission denied.', 'appointdash' ) );
	}

	/**
	 * @return array<string,mixed>
	 */
	private function booking_form_data(): array {
		check_admin_referer( 'appointdash_booking_action', 'appointdash_booking_nonce' );

		$timezone   = (string) $this->settings->get( 'default_timezone', 'UTC' );
		$local_date = sanitize_text_field( wp_unslash( $_POST['booking_date'] ?? '' ) );
		$local_time = Sanitizer::time( sanitize_text_field( wp_unslash( $_POST['booking_time'] ?? '' ) ) );

		$data = array(
			'location_id'       => absint( $_POST['location_id'] ?? 0 ),
			'service_id'        => absint( $_POST['service_id'] ?? 0 ),
			'staff_id'          => absint( $_POST['staff_id'] ?? 0 ),
			'customer_id'       => absint( $_POST['customer_id'] ?? 0 ),
			'starts_at_utc'     => DateTimeHelper::local_to_utc( trim( $local_date . ' ' . substr( $local_time, 0, 5 ) . ':00' ), $timezone ),
			'customer_timezone' => $timezone,
			'customer_note'     => sanitize_text_field( wp_unslash( $_POST['customer_note'] ?? '' ) ),
			'admin_note'        => sanitize_text_field( wp_unslash( $_POST['admin_note'] ?? '' ) ),
			'status'            => Sanitizer::status( sanitize_text_field( wp_unslash( $_POST['status'] ?? 'pending' ) ), array( 'pending', 'confirmed', 'rejected', 'cancelled', 'completed', 'archived' ), 'pending' ),
		);


		return $data;
	}

	private function store_notice( string $code, string $error = '', string $custom = '' ): void {
		set_transient(
			'appointdash_bookings_notice_' . get_current_user_id(),
			array(
				'code'   => $code,
				'error'  => $error,
				'custom' => $custom,
			),
			30
		);
	}

	/**
	 * Persist submitted create/edit fields so the form can be restored after a failed redirect.
	 */
	private function store_sticky_form(): void {
		check_admin_referer( 'appointdash_booking_action', 'appointdash_booking_nonce' );


		set_transient(
			$this->sticky_form_key(),
			array(
				'location_id'         => absint( $_POST['location_id'] ?? 0 ),
				'service_id'          => absint( $_POST['service_id'] ?? 0 ),
				'staff_id'            => absint( $_POST['staff_id'] ?? 0 ),
				'customer_id'         => absint( $_POST['customer_id'] ?? 0 ),
				'booking_date'        => sanitize_text_field( wp_unslash( $_POST['booking_date'] ?? '' ) ),
				'booking_time'        => substr( Sanitizer::time( sanitize_text_field( wp_unslash( $_POST['booking_time'] ?? '' ) ) ), 0, 5 ),
				'customer_note'       => sanitize_text_field( wp_unslash( $_POST['customer_note'] ?? '' ) ),
				'admin_note'          => sanitize_text_field( wp_unslash( $_POST['admin_note'] ?? '' ) ),
				'status'              => Sanitizer::status( sanitize_text_field( wp_unslash( $_POST['status'] ?? 'pending' ) ), array( 'pending', 'confirmed', 'rejected', 'cancelled', 'completed', 'archived' ), 'pending' ),
			),
			300
		);
	}

	/**
	 * @return array<string,mixed>|null
	 */
	private function get_sticky_form(): ?array {
		$key  = $this->sticky_form_key();
		$data = get_transient( $key );
		delete_transient( $key );

		return is_array( $data ) ? $data : null;
	}

	private function clear_sticky_form(): void {
		delete_transient( $this->sticky_form_key() );
	}

	private function sticky_form_key(): string {
		return 'appointdash_booking_form_sticky_' . get_current_user_id();
	}

	/**
	 * Overlay sticky POST values onto an existing booking row (or a blank create object).
	 *
	 * @param object|null         $booking Existing booking or null on create.
	 * @param array<string,mixed> $sticky  Sticky field values.
	 */
	private function apply_sticky_to_booking( ?object $booking, array $sticky ): object {
		$row = $booking ? clone $booking : (object) array( 'id' => 0 );

		$row->location_id   = (int) ( $sticky['location_id'] ?? 0 );
		$row->service_id    = (int) ( $sticky['service_id'] ?? 0 );
		$row->staff_id      = (int) ( $sticky['staff_id'] ?? 0 );
		$row->customer_id   = (int) ( $sticky['customer_id'] ?? 0 );
		$row->customer_note = (string) ( $sticky['customer_note'] ?? '' );
		$row->admin_note    = (string) ( $sticky['admin_note'] ?? '' );
		$row->status        = (string) ( $sticky['status'] ?? ( $booking->status ?? 'pending' ) );

		return $row;
	}

	/**
	 * @return array{message:string,type:string}
	 */
	private function get_notice(): array {
		$data = get_transient( 'appointdash_bookings_notice_' . get_current_user_id() );
		delete_transient( 'appointdash_bookings_notice_' . get_current_user_id() );

		if ( ! is_array( $data ) ) {
			return array(
				'message' => '',
				'type'    => 'success',
			);
		}

		if ( ! empty( $data['custom'] ) ) {
			$type = ( 'error' === ( $data['code'] ?? '' ) ) ? 'error' : 'success';
			return array(
				'message' => (string) $data['custom'],
				'type'    => $type,
			);
		}

		$messages = array(
			'created'             => __( 'Booking created.', 'appointdash' ),
			'updated'             => __( 'Booking updated.', 'appointdash' ),
			'approved'            => __( 'Booking approved.', 'appointdash' ),
			'rejected'            => __( 'Booking rejected.', 'appointdash' ),
			'archived'            => __( 'Booking archived.', 'appointdash' ),
			'deleted'             => __( 'Booking archived.', 'appointdash' ),
			'cancelled'           => __( 'Booking cancelled.', 'appointdash' ),
			'reschedule_approved' => __( 'Reschedule approved.', 'appointdash' ),
			'reschedule_rejected' => __( 'Reschedule request rejected.', 'appointdash' ),
		);

		if ( 'error' === $data['code'] ) {
			return array(
				'message' => $data['error'] ?: __( 'Action failed.', 'appointdash' ),
				'type'    => 'error',
			);
		}

		return array(
			'message' => $messages[ $data['code'] ] ?? '',
			'type'    => 'success',
		);
	}
}
