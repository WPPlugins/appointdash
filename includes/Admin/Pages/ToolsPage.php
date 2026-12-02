<?php
/**
 * Admin tools: CSV export/import.
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Admin\Pages;

use AmtekBooking\Admin\View;
use AmtekBooking\Database\Repositories\ImportJobRepository;
use AmtekBooking\Database\Repositories\LocationRepository;
use AmtekBooking\Database\Repositories\ServiceRepository;
use AmtekBooking\Database\Repositories\SettingsRepository;
use AmtekBooking\Database\Repositories\StaffRepository;
use AmtekBooking\Domain\Booking\BookingService;
use AmtekBooking\Domain\Tools\CsvService;
use AmtekBooking\Support\Sanitizer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ToolsPage {

	private CsvService $csv;
	private ImportJobRepository $jobs;
	private SettingsRepository $settings;

	public function __construct() {
		$this->csv      = new CsvService();
		$this->jobs     = new ImportJobRepository();
		$this->settings = new SettingsRepository();
	}

	public function register_handlers(): void {
		add_action( 'admin_init', array( $this, 'handle_requests' ) );
	}

	public function handle_requests(): void {
		if ( ! isset( $_GET['page'] ) || 'appointdash-tools' !== $_GET['page'] ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}

		if ( isset( $_POST['appointdash_export_bookings'], $_POST['appointdash_tools_nonce'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$this->handle_export();
			return;
		}

		if ( isset( $_POST['appointdash_import_csv'], $_POST['appointdash_tools_nonce'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$this->handle_import();
		}
	}

	public function render(): void {
		if ( ! current_user_can( 'appointdash_export_data' ) && ! current_user_can( 'appointdash_import_data' ) ) {
			wp_die( esc_html__( 'You do not have permission to use import/export tools.', 'appointdash' ) );
		}

		$preview = get_transient( 'appointdash_import_preview_' . get_current_user_id() );
		if ( is_array( $preview ) ) {
			delete_transient( 'appointdash_import_preview_' . get_current_user_id() );
		} else {
			$preview = null;
		}

		View::render(
			'tools/main',
			array(
				'notice'        => $this->get_notice(),
				'errors'        => $this->get_errors(),
				'preview'       => $preview,
				'recent_jobs'   => $this->jobs->recent( 15 ),
				'all_staff'     => ( new StaffRepository() )->search_and_filter( array( 'status' => 'active' ) ),
				'all_services'  => ( new ServiceRepository() )->search_and_filter( array( 'status' => 'active' ) ),
				'all_locations' => ( new LocationRepository() )->search_and_filter( array( 'status' => 'active' ) ),
				'timezone'      => $this->settings->get( 'default_timezone', 'UTC' ),
				'can_export'    => current_user_can( 'appointdash_export_data' ),
				'can_import'    => current_user_can( 'appointdash_import_data' ),
				'max_series'    => BookingService::MAX_SERIES_OCCURRENCES,
				'wc_status'     => $this->woocommerce_status(),
			)
		);
	}

	private function handle_export(): void {
		if ( ! current_user_can( 'appointdash_export_data' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'appointdash' ) );
		}

		check_admin_referer( 'appointdash_tools_action', 'appointdash_tools_nonce' );

		$status = isset( $_POST['status'] ) ? sanitize_text_field( wp_unslash( $_POST['status'] ) ) : '';
		$filters = array(
			'staff_id'    => isset( $_POST['staff_id'] ) ? absint( $_POST['staff_id'] ) : 0,
			'service_id'  => isset( $_POST['service_id'] ) ? absint( $_POST['service_id'] ) : 0,
			'location_id' => isset( $_POST['location_id'] ) ? absint( $_POST['location_id'] ) : 0,
			'date_from'   => isset( $_POST['date_from'] ) ? sanitize_text_field( wp_unslash( $_POST['date_from'] ) ) : '',
			'date_to'     => isset( $_POST['date_to'] ) ? sanitize_text_field( wp_unslash( $_POST['date_to'] ) ) : '',
			'timezone'    => $this->settings->get( 'default_timezone', 'UTC' ),
		);

		if ( '' !== $status ) {
			$filters['status'] = $status;
		} else {
			$filters['exclude_archived'] = true;
		}

		$this->csv->export_bookings( array_filter( $filters ) );
	}

	private function handle_import(): void {
		if ( ! current_user_can( 'appointdash_import_data' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'appointdash' ) );
		}

		check_admin_referer( 'appointdash_tools_action', 'appointdash_tools_nonce' );

		$import_type = sanitize_text_field( wp_unslash( $_POST['import_type'] ?? '' ) );
		$mode        = sanitize_text_field( wp_unslash( $_POST['import_mode'] ?? 'preview' ) );
		$preview_only = 'commit' !== $mode;

		if ( ! in_array( $import_type, array( 'customers', 'bookings' ), true ) ) {
			$this->store_errors( array( __( 'Choose a valid import type.', 'appointdash' ) ) );
			wp_safe_redirect( admin_url( 'admin.php?page=appointdash-tools' ) );
			exit;
		}

		if ( empty( $_FILES['csv_file']['tmp_name'] ) ) {
			$this->store_errors( array( __( 'Please choose a CSV file to upload.', 'appointdash' ) ) );
			wp_safe_redirect( admin_url( 'admin.php?page=appointdash-tools' ) );
			exit;
		}

		$appointdash_upload = array(
			'name'     => isset( $_FILES['csv_file']['name'] ) ? sanitize_file_name( wp_unslash( (string) $_FILES['csv_file']['name'] ) ) : 'import.csv',
			// tmp_name is a server-generated path, not user text. wp_unslash() would strip
			// Windows backslashes, and the path is checked with is_uploaded_file() below.
			'tmp_name' => isset( $_FILES['csv_file']['tmp_name'] ) ? sanitize_text_field( $_FILES['csv_file']['tmp_name'] ) : '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash
			'error'    => isset( $_FILES['csv_file']['error'] ) ? (int) $_FILES['csv_file']['error'] : UPLOAD_ERR_NO_FILE,
			'size'     => isset( $_FILES['csv_file']['size'] ) ? (int) $_FILES['csv_file']['size'] : 0,
		);
		$filename = $appointdash_upload['name'];
		$tmp      = $appointdash_upload['tmp_name'];

		$ext = strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) );
		if ( 'csv' !== $ext || UPLOAD_ERR_OK !== $appointdash_upload['error'] || '' === $tmp || ! is_uploaded_file( $tmp ) ) {
			$this->store_errors( array( __( 'Only .csv files are allowed.', 'appointdash' ) ) );
			wp_safe_redirect( admin_url( 'admin.php?page=appointdash-tools' ) );
			exit;
		}

		$result = $this->csv->process_upload( $import_type, $tmp, $filename, $preview_only );

		if ( empty( $result['success'] ) ) {
			$this->store_errors( $result['errors'] ?? array( __( 'Import failed.', 'appointdash' ) ) );
			wp_safe_redirect( admin_url( 'admin.php?page=appointdash-tools' ) );
			exit;
		}

		if ( $preview_only ) {
			set_transient(
				'appointdash_import_preview_' . get_current_user_id(),
				array(
					'import_type' => $import_type,
					'total'       => (int) ( $result['total'] ?? 0 ),
					'successful'  => (int) ( $result['successful'] ?? 0 ),
					'failed'      => (int) ( $result['failed'] ?? 0 ),
					'rows'        => array_slice( $result['rows'] ?? array(), 0, 50 ),
				),
				120
			);
			$this->store_notice( 'preview' );
		} else {
			$this->store_notice(
				sprintf(
					'imported:%d:%d:%d:%d',
					(int) ( $result['total'] ?? 0 ),
					(int) ( $result['successful'] ?? 0 ),
					(int) ( $result['failed'] ?? 0 ),
					(int) ( $result['appointments'] ?? 0 )
				)
			);
		}

		wp_safe_redirect( admin_url( 'admin.php?page=appointdash-tools' ) );
		exit;
	}

	/**
	 * @return array{active:bool,message:string}
	 */
	private function woocommerce_status(): array {
		$active = class_exists( 'WooCommerce' ) || defined( 'WC_VERSION' );
		return array(
			'active'  => $active,
			'message' => $active
				? __( 'WooCommerce is active. AppointDash uses its own namespaces, tables, and REST routes — no cart/session dependency.', 'appointdash' )
				: __( 'WooCommerce is not active. AppointDash runs independently with no WooCommerce dependency.', 'appointdash' ),
		);
	}

	private function store_notice( string $code ): void {
		set_transient( 'appointdash_tools_notice_' . get_current_user_id(), $code, 30 );
	}

	/**
	 * @param string[] $errors Error messages.
	 */
	private function store_errors( array $errors ): void {
		set_transient( 'appointdash_tools_errors_' . get_current_user_id(), $errors, 30 );
	}

	private function get_notice(): string {
		$code = get_transient( 'appointdash_tools_notice_' . get_current_user_id() );
		delete_transient( 'appointdash_tools_notice_' . get_current_user_id() );

		if ( ! is_string( $code ) || '' === $code ) {
			return '';
		}

		if ( 'preview' === $code ) {
			return __( 'Import preview ready. Review the results below, then upload again with “Import now” to commit.', 'appointdash' );
		}

		if ( str_starts_with( $code, 'imported:' ) ) {
			$parts   = explode( ':', $code );
			$ok_rows = (int) ( $parts[2] ?? 0 );
			$created = (int) ( $parts[4] ?? 0 );
			$message = sprintf(
				/* translators: 1: total rows, 2: successful, 3: failed */
				__( 'Import finished: %1$d rows processed, %2$d successful, %3$d failed.', 'appointdash' ),
				(int) ( $parts[1] ?? 0 ),
				$ok_rows,
				(int) ( $parts[3] ?? 0 )
			);


			return $message;
		}

		return '';
	}

	/**
	 * @return string[]
	 */
	private function get_errors(): array {
		$errors = get_transient( 'appointdash_tools_errors_' . get_current_user_id() );
		delete_transient( 'appointdash_tools_errors_' . get_current_user_id() );
		return is_array( $errors ) ? $errors : array();
	}
}
