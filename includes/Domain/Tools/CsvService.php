<?php
/**
 * CSV export/import for bookings and customers.
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Domain\Tools;

use AmtekBooking\Database\Repositories\BookingRepository;
use AmtekBooking\Database\Repositories\CustomerRepository;
use AmtekBooking\Database\Repositories\ImportJobRepository;
use AmtekBooking\Database\Repositories\LocationRepository;
use AmtekBooking\Database\Repositories\ServiceRepository;
use AmtekBooking\Database\Repositories\SettingsRepository;
use AmtekBooking\Database\Repositories\StaffRepository;
use AmtekBooking\Domain\Booking\BookingService;
use AmtekBooking\Domain\Customer\CustomerService;
use AmtekBooking\Support\DateTime as DateTimeHelper;
use AmtekBooking\Support\Sanitizer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound

final class CsvService {

	private BookingRepository $bookings;
	private CustomerRepository $customers;
	private ServiceRepository $services;
	private StaffRepository $staff;
	private LocationRepository $locations;
	private SettingsRepository $settings;
	private ImportJobRepository $jobs;
	private CustomerService $customer_service;
	private BookingService $booking_service;

	public function __construct() {
		$this->bookings         = new BookingRepository();
		$this->customers        = new CustomerRepository();
		$this->services         = new ServiceRepository();
		$this->staff            = new StaffRepository();
		$this->locations        = new LocationRepository();
		$this->settings         = new SettingsRepository();
		$this->jobs             = new ImportJobRepository();
		$this->customer_service = new CustomerService();
		$this->booking_service  = BookingService::make();
	}

	/**
	 * Stream bookings CSV matching the given filters.
	 *
	 * @param array<string,mixed> $filters Booking list filters.
	 */
	public function export_bookings( array $filters ): void {
		$tz   = (string) ( $filters['timezone'] ?? $this->settings->get( 'default_timezone', 'UTC' ) );
		$rows = $this->bookings->search_and_filter( $filters );

		$filename = 'appointdash-bookings-' . gmdate( 'Y-m-d-His' ) . '.csv';
		$this->send_csv_headers( $filename );

		try {
			$out = new \SplFileObject( 'php://output', 'w' );
		} catch ( \RuntimeException $e ) {
			exit;
		}

		$out->fputcsv(
			array(
				'id',
				'status',
				'date',
				'time',
				'starts_at_utc',
				'service_id',
				'service',
				'staff_id',
				'staff',
				'location_id',
				'customer_id',
				'customer_name',
				'customer_email',
				'customer_phone',
				'customer_note',
				'admin_note',
			)
		);

		foreach ( $rows as $booking ) {
			$service  = $this->services->find( (int) $booking->service_id );
			$staff    = $this->staff->find( (int) $booking->staff_id );
			$customer = $this->customers->find( (int) $booking->customer_id );
			$local    = DateTimeHelper::utc_to_local( (string) $booking->starts_at_utc, $tz );
			$date     = substr( $local, 0, 10 );
			$time     = substr( $local, 11, 5 );

			$out->fputcsv(
				array(
					$this->csv_cell( (string) $booking->id ),
					$this->csv_cell( (string) $booking->status ),
					$this->csv_cell( $date ),
					$this->csv_cell( $time ),
					$this->csv_cell( (string) $booking->starts_at_utc ),
					$this->csv_cell( (string) $booking->service_id ),
					$this->csv_cell( $service ? (string) $service->name : '' ),
					$this->csv_cell( (string) $booking->staff_id ),
					$this->csv_cell( $staff ? (string) $staff->display_name : '' ),
					$this->csv_cell( (string) ( $booking->location_id ?? '' ) ),
					$this->csv_cell( (string) $booking->customer_id ),
					$this->csv_cell( $customer ? trim( (string) $customer->first_name . ' ' . (string) ( $customer->last_name ?? '' ) ) : '' ),
					$this->csv_cell( $customer ? (string) $customer->email : '' ),
					$this->csv_cell( $customer ? (string) ( $customer->phone ?? '' ) : '' ),
					$this->csv_cell( (string) ( $booking->customer_note ?? '' ) ),
					$this->csv_cell( (string) ( $booking->admin_note ?? '' ) ),
				)
			);
		}

		unset( $out );
		exit;
	}

	/**
	 * Preview or import a CSV file.
	 *
	 * @return array{success:bool,preview?:bool,rows?:array,total?:int,successful?:int,failed?:int,errors?:array,job_id?:int}
	 */
	public function process_upload( string $import_type, string $tmp_path, string $filename, bool $preview_only ): array {
		if ( ! in_array( $import_type, array( 'customers', 'bookings' ), true ) ) {
			return array(
				'success' => false,
				'errors'  => array( __( 'Invalid import type.', 'appointdash' ) ),
			);
		}

		$parsed = $this->parse_csv_file( $tmp_path );
		if ( ! $parsed['success'] ) {
			return $parsed;
		}

		/** @var array<int,array<string,string>> $rows */
		$rows = $parsed['rows'];

		if ( 'customers' === $import_type ) {
			$result = $this->import_customers( $rows, $preview_only );
		} else {
			$result = $this->import_bookings( $rows, $preview_only );
		}

		if ( ! $preview_only && $result['success'] ) {
			$job_id = $this->jobs->create(
				array(
					'import_type'     => $import_type,
					'filename'        => $filename,
					'status'          => 'completed',
					'total_rows'      => (int) ( $result['total'] ?? 0 ),
					'successful_rows' => (int) ( $result['successful'] ?? 0 ),
					'failed_rows'     => (int) ( $result['failed'] ?? 0 ),
					'error_log'       => $result['row_errors'] ?? array(),
				)
			);
			$result['job_id'] = $job_id;
		}

		return $result;
	}

	/**
	 * @param array<int,array<string,string>> $rows Normalized rows.
	 * @return array{success:bool,preview?:bool,rows?:array,total:int,successful:int,failed:int,row_errors:array}
	 */
	private function import_customers( array $rows, bool $preview_only ): array {
		$report_rows = array();
		$successful  = 0;
		$failed      = 0;
		$row_errors  = array();

		foreach ( $rows as $index => $row ) {
			$line = $index + 2; // header is line 1
			$email = Sanitizer::email( $row['email'] ?? '' );
			$data  = array(
				'first_name'         => $row['first_name'] ?? '',
				'last_name'          => $row['last_name'] ?? '',
				'email'              => $email,
				'phone'              => $row['phone'] ?? '',
				'timezone'           => $row['timezone'] ?? '',
				'status'             => $row['status'] ?? 'active',
				'notes'              => $row['notes'] ?? '',
				'password'           => '',
				'send_account_email' => false,
			);

			$existing = $email ? $this->customers->find_by_email( $email ) : null;
			$action   = $existing ? 'skip_duplicate' : 'create';

			if ( $preview_only ) {
				$errors = array();
				if ( '' === trim( (string) ( $data['first_name'] ?? '' ) ) ) {
					$errors[] = __( 'First name is required.', 'appointdash' );
				}
				if ( '' === $email ) {
					$errors[] = __( 'Valid email is required.', 'appointdash' );
				}
				if ( '' === trim( (string) ( $data['phone'] ?? '' ) ) ) {
					$errors[] = __( 'Phone is required.', 'appointdash' );
				}
				if ( $existing ) {
					$errors[] = __( 'Duplicate email — will be skipped.', 'appointdash' );
				}

				$ok = empty( $errors ) || ( $existing && count( $errors ) === 1 );
				$report_rows[] = array(
					'line'   => $line,
					'label'  => $email ?: ( $data['first_name'] ?: __( 'Row', 'appointdash' ) ),
					'action' => $existing ? 'skip' : 'create',
					'ok'     => $ok && ! $existing,
					'errors' => $errors,
				);
				if ( $existing || ! empty( $errors ) ) {
					++$failed;
				} else {
					++$successful;
				}
				continue;
			}

			if ( $existing ) {
				++$failed;
				$row_errors[] = array(
					'line'    => $line,
					'message' => sprintf(
						/* translators: %s: email */
						__( 'Skipped duplicate email: %s', 'appointdash' ),
						$email
					),
				);
				continue;
			}

			$result = $this->customer_service->admin_create( $data );
			if ( ! empty( $result['success'] ) ) {
				++$successful;
			} else {
				++$failed;
				$row_errors[] = array(
					'line'    => $line,
					'message' => implode( ' ', $result['errors'] ?? array( __( 'Unable to create customer.', 'appointdash' ) ) ),
				);
			}
		}

		return array(
			'success'    => true,
			'preview'    => $preview_only,
			'rows'       => $report_rows,
			'total'      => count( $rows ),
			'successful' => $successful,
			'failed'     => $failed,
			'row_errors' => $row_errors,
		);
	}

	/**
	 * @param array<int,array<string,string>> $rows Normalized rows.
	 * @return array{success:bool,preview?:bool,rows?:array,total:int,successful:int,failed:int,row_errors:array}
	 */
	private function import_bookings( array $rows, bool $preview_only ): array {
		$tz           = $this->settings->get( 'default_timezone', 'UTC' );
		$report_rows  = array();
		$successful   = 0;
		$failed       = 0;
		$row_errors   = array();
		$appointments = 0;

		foreach ( $rows as $index => $row ) {
			$line   = $index + 2;
			$parsed = $this->resolve_booking_row( $row, $tz );
			$action = 'create';

			if ( $preview_only ) {
				$report_rows[] = array(
					'line'   => $line,
					'label'  => $parsed['label'],
					'action' => empty( $parsed['errors'] ) ? $action : 'error',
					'ok'     => empty( $parsed['errors'] ),
					'errors' => $parsed['errors'],
				);
				if ( empty( $parsed['errors'] ) ) {
					++$successful;
				} else {
					++$failed;
				}
				continue;
			}

			if ( ! empty( $parsed['errors'] ) ) {
				++$failed;
				$row_errors[] = array(
					'line'    => $line,
					'message' => implode( ' ', $parsed['errors'] ),
				);
				continue;
			}

			$result = $this->booking_service->create( $parsed['data'] );
			if ( ! empty( $result['success'] ) ) {
				$booking_id = (int) ( $result['booking_id'] ?? 0 );
				$status     = Sanitizer::status( $row['status'] ?? 'pending', array( 'pending', 'confirmed' ), 'pending' );

				/**
				 * Every booking a single CSV row created. A row that expands
				 * into several bookings is widened by its add-on.
				 *
				 * @param int[]               $booking_ids Booking IDs.
				 * @param array<string,mixed> $result      Create result.
				 */
				$booking_ids = (array) apply_filters(
					'appointdash_csv_row_booking_ids',
					array( $booking_id ),
					$result
				);
				$booking_ids = array_filter( $booking_ids );

				// Promote to confirmed without emails when CSV requests it and create left it pending.
				if ( 'confirmed' === $status && 'pending' === ( $result['status'] ?? '' ) ) {
					foreach ( $booking_ids as $id ) {
						$this->confirm_imported_booking( $id );
					}
					/**
					 * A row the importer confirmed. An add-on that grouped the
					 * created bookings updates its own record here.
					 *
					 * @param array<string,mixed> $result Create result.
					 */
					do_action( 'appointdash_csv_row_confirmed', $result );
				}

				// Occurrences whose slot was already taken are skipped, not failed.
				foreach ( $result['warnings'] ?? array() as $warning ) {
					$row_errors[] = array(
						'line'    => $line,
						'message' => $warning,
					);
				}

				$appointments += count( $booking_ids );
				++$successful;
			} else {
				++$failed;
				$row_errors[] = array(
					'line'    => $line,
					'message' => implode( ' ', $result['errors'] ?? array( __( 'Unable to create booking.', 'appointdash' ) ) ),
				);
			}
		}

		return array(
			'success'      => true,
			'preview'      => $preview_only,
			'rows'         => $report_rows,
			'total'        => count( $rows ),
			'successful'   => $successful,
			'failed'       => $failed,
			'row_errors'   => $row_errors,
			'appointments' => $appointments,
		);
	}

	/**
	 * Confirm an imported booking directly, bypassing approval emails.
	 */
	private function confirm_imported_booking( int $booking_id ): void {
		$this->bookings->update_booking(
			$booking_id,
			array(
				'status'          => 'confirmed',
				'approved_at_utc' => DateTimeHelper::now_utc(),
				'approved_by'     => get_current_user_id(),
			)
		);
		do_action( 'appointdash_after_booking_confirmed', $booking_id );
	}

	/**
	 * @param array<string,string> $row CSV row.
	 * @return array{errors:string[],data?:array,label:string}
	 */
	private function resolve_booking_row( array $row, string $tz ): array {
		$errors = array();
		$email  = Sanitizer::email( $row['customer_email'] ?? '' );
		$date   = Sanitizer::text( $row['date'] ?? '' );
		$time   = Sanitizer::text( $row['time'] ?? '' );

		$customer = $email ? $this->customers->find_by_email( $email ) : null;
		if ( ! $customer ) {
			$errors[] = __( 'Customer email not found. Import customers first.', 'appointdash' );
		}

		$service = null;
		if ( ! empty( $row['service_id'] ) ) {
			$service = $this->services->find( (int) $row['service_id'] );
		} elseif ( ! empty( $row['service'] ) ) {
			$service = $this->find_service_by_name( (string) $row['service'] );
		}
		if ( ! $service ) {
			$errors[] = __( 'Service not found (service_id or service name).', 'appointdash' );
		}

		$staff = null;
		if ( ! empty( $row['staff_id'] ) ) {
			$staff = $this->staff->find( (int) $row['staff_id'] );
		} elseif ( ! empty( $row['staff'] ) ) {
			$staff = $this->find_staff_by_name( (string) $row['staff'] );
		}
		if ( ! $staff ) {
			$errors[] = __( 'Staff not found (staff_id or staff name).', 'appointdash' );
		}

		$location_id = 0;
		if ( ! empty( $row['location_id'] ) ) {
			$location = $this->locations->find( (int) $row['location_id'] );
			if ( ! $location ) {
				$errors[] = __( 'Location ID is invalid.', 'appointdash' );
			} else {
				$location_id = (int) $location->id;
			}
		}

		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			$errors[] = __( 'Date must be YYYY-MM-DD.', 'appointdash' );
		}
		if ( ! preg_match( '/^\d{2}:\d{2}$/', $time ) ) {
			$errors[] = __( 'Time must be HH:MM (24-hour).', 'appointdash' );
		}


		$label = trim( $email . ' ' . $date . ' ' . $time );
		if ( ! empty( $errors ) ) {
			return array(
				'errors' => $errors,
				'label'  => $label ?: __( 'Row', 'appointdash' ),
			);
		}

		$starts_utc = DateTimeHelper::local_to_utc( $date . ' ' . $time . ':00', $tz );

		$data = array(
			'service_id'        => (int) $service->id,
			'staff_id'          => (int) $staff->id,
			'location_id'       => $location_id,
			'customer_id'       => (int) $customer->id,
			'starts_at_utc'     => $starts_utc,
			'customer_timezone' => $tz,
			'customer_note'     => Sanitizer::textarea( $row['customer_note'] ?? '' ),
			'created_by'        => get_current_user_id(),
			'skip_emails'       => true,
		);


		$parsed = array(
			'errors'    => array(),
			'label'     => $label,
			'data'      => $data,
		);

		/**
		 * Read columns this plugin does not know about.
		 *
		 * An add-on returns the same shape with its own fields merged into
		 * `data` and any validation messages appended to `errors`.
		 *
		 * @param array<string,mixed> $parsed     Parsed row.
		 * @param array<string,mixed> $row        Raw CSV row.
		 * @param string              $date_local Local appointment date.
		 */
		return (array) apply_filters( 'appointdash_csv_booking_row', $parsed, $row, $date );
	}



	/**
	 * @return object|null
	 */
	private function find_service_by_name( string $name ) {
		foreach ( $this->services->search_and_filter( array() ) as $service ) {
			if ( 0 === strcasecmp( (string) $service->name, $name ) ) {
				return $service;
			}
		}
		return null;
	}

	/**
	 * @return object|null
	 */
	private function find_staff_by_name( string $name ) {
		foreach ( $this->staff->search_and_filter( array() ) as $member ) {
			if ( 0 === strcasecmp( (string) $member->display_name, $name ) ) {
				return $member;
			}
		}
		return null;
	}

	/**
	 * @return array{success:bool,rows?:array<int,array<string,string>>,errors?:string[]}
	 */
	private function parse_csv_file( string $path ): array {
		if ( ! is_readable( $path ) ) {
			return array(
				'success' => false,
				'errors'  => array( __( 'Unable to read the uploaded file.', 'appointdash' ) ),
			);
		}

		try {
			$handle = new \SplFileObject( $path, 'r' );
		} catch ( \RuntimeException $e ) {
			return array(
				'success' => false,
				'errors'  => array( __( 'Unable to open the uploaded file.', 'appointdash' ) ),
			);
		}

		$header = $handle->fgetcsv();
		if ( ! is_array( $header ) || array( null ) === $header || empty( $header ) ) {
			return array(
				'success' => false,
				'errors'  => array( __( 'CSV file is empty or missing a header row.', 'appointdash' ) ),
			);
		}

		$keys = array_map(
			static function ( $col ): string {
				return strtolower( trim( (string) $col ) );
			},
			$header
		);

		$rows = array();
		while ( ! $handle->eof() ) {
			$data = $handle->fgetcsv();
			if ( ! is_array( $data ) || array( null ) === $data ) {
				continue;
			}
			if ( $this->is_empty_csv_row( $data ) ) {
				continue;
			}
			$row = array();
			foreach ( $keys as $i => $key ) {
				if ( '' === $key ) {
					continue;
				}
				$row[ $key ] = isset( $data[ $i ] ) ? trim( (string) $data[ $i ] ) : '';
			}
			$rows[] = $row;
		}
		unset( $handle );

		if ( empty( $rows ) ) {
			return array(
				'success' => false,
				'errors'  => array( __( 'No data rows found in the CSV.', 'appointdash' ) ),
			);
		}

		return array(
			'success' => true,
			'rows'    => $rows,
		);
	}

	/**
	 * @param array<int,mixed> $row Raw CSV row.
	 */
	private function is_empty_csv_row( array $row ): bool {
		foreach ( $row as $cell ) {
			if ( '' !== trim( (string) $cell ) ) {
				return false;
			}
		}
		return true;
	}

	private function send_csv_headers( string $filename ): void {
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		echo "\xEF\xBB\xBF"; // UTF-8 BOM for Excel.
	}

	/**
	 * Escape CSV formula injection.
	 */
	private function csv_cell( string $value ): string {
		if ( '' === $value ) {
			return '';
		}
		if ( preg_match( '/^[=+\-@\t\r]/', $value ) ) {
			return "'" . $value;
		}
		return $value;
	}
}
