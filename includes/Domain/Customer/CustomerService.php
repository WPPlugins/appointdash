<?php
/**
 * Customer registration and profile management.
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Domain\Customer;

use AmtekBooking\Core\Capabilities;
use AmtekBooking\Database\Repositories\CustomerRepository;
use AmtekBooking\Database\Repositories\SettingsRepository;
use AmtekBooking\Domain\Notification\EmailService;
use AmtekBooking\Support\Countries;
use AmtekBooking\Support\Sanitizer;
use AmtekBooking\Support\Timezone;
use AmtekBooking\Support\Validator;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound

final class CustomerService {

	private CustomerRepository $customers;

	public function __construct() {
		$this->customers = new CustomerRepository();
	}

	/**
	 * @param array<string,mixed> $data first_name, last_name, email, password, password_confirm, phone, timezone.
	 * @return array{success:bool,customer_id?:int,errors?:string[],wp_user_id?:int}
	 */
	public function register( array $data ): array {
		$first_name = Sanitizer::text( (string) ( $data['first_name'] ?? '' ) );
		$last_name  = Sanitizer::text( (string) ( $data['last_name'] ?? '' ) );
		$email      = Sanitizer::email( (string) ( $data['email'] ?? '' ) );
		$password   = (string) ( $data['password'] ?? '' );
		$confirm    = (string) ( $data['password_confirm'] ?? '' );
		$phone      = Sanitizer::text( (string) ( $data['phone'] ?? '' ) );
		$fallback_tz = (string) ( new SettingsRepository() )->get( 'default_timezone', 'America/New_York' );
		$timezone    = Timezone::sanitize( Sanitizer::text( (string) ( $data['timezone'] ?? '' ) ), $fallback_tz );

		$errors = array_merge(
			Validator::required_string( $first_name, __( 'First name', 'appointdash' ) ),
			Validator::email( $email, __( 'Email', 'appointdash' ), true ),
			Validator::required_string( $phone, __( 'Phone', 'appointdash' ) ),
			Validator::required_string( $password, __( 'Password', 'appointdash' ) )
		);

		if ( strlen( $password ) < 6 ) {
			$errors[] = __( 'Password must be at least 6 characters.', 'appointdash' );
		}

		if ( $password !== $confirm ) {
			$errors[] = __( 'Passwords do not match.', 'appointdash' );
		}

		if ( email_exists( $email ) ) {
			$errors[] = __( 'An account with this email already exists. Please log in.', 'appointdash' );
		}

		if ( ! empty( $errors ) ) {
			return array( 'success' => false, 'errors' => $errors );
		}

		$wp_user_id = $this->insert_customer_user( $email, $password, $first_name, $last_name );
		if ( is_wp_error( $wp_user_id ) ) {
			return array( 'success' => false, 'errors' => array( $wp_user_id->get_error_message() ) );
		}

		// Flag hides portal customers from Users → All.
		update_user_meta( (int) $wp_user_id, 'show_admin_bar_front', 'false' );
		Capabilities::mark_portal_customer( (int) $wp_user_id );

		$customer_id = $this->customers->create(
			array(
				'wp_user_id' => $wp_user_id,
				'first_name' => $first_name,
				'last_name'  => $last_name ?: null,
				'email'      => $email,
				'phone'      => $phone,
				'timezone'   => $timezone,
			)
		);

		do_action( 'appointdash_after_customer_created', $customer_id );

		return array(
			'success'     => true,
			'customer_id' => $customer_id,
			'wp_user_id'  => $wp_user_id,
		);
	}

	/**
	 * @return array{success:bool,customer_id?:int,wp_user_id?:int,errors?:string[]}
	 */
	public function login( string $email, string $password ): array {
		$email = Sanitizer::email( $email );
		$errors = array_merge(
			Validator::email( $email, __( 'Email', 'appointdash' ), true ),
			Validator::required_string( $password, __( 'Password', 'appointdash' ) )
		);

		if ( ! empty( $errors ) ) {
			return array( 'success' => false, 'errors' => $errors );
		}

		$user = get_user_by( 'email', $email );
		if ( ! $user ) {
			return array(
				'success' => false,
				'errors'  => array( __( 'Invalid email or password.', 'appointdash' ) ),
			);
		}

		$authenticated = $this->sign_in( (string) $user->user_login, $password );
		if ( is_wp_error( $authenticated ) ) {
			return array(
				'success' => false,
				'errors'  => array( __( 'Invalid email or password.', 'appointdash' ) ),
			);
		}

		$customer = $this->get_or_create_for_current_user();
		if ( ! $customer ) {
			return array(
				'success' => false,
				'errors'  => array( __( 'Unable to load customer profile.', 'appointdash' ) ),
			);
		}

		return array(
			'success'     => true,
			'customer_id' => (int) $customer->id,
			'wp_user_id'  => (int) $authenticated->ID,
		);
	}

	/**
	 * Log a customer in through WordPress's own wp_signon().
	 *
	 * wp_signon() runs the authenticate filters and fires wp_login, so login
	 * limiters, two-factor and other security plugins apply as on wp-login.php.
	 * It also sets the auth cookies. The plugin never builds cookies itself.
	 *
	 * @return \WP_User|\WP_Error
	 */
	public function sign_in( string $user_login, string $password ) {
		$user = wp_signon(
			array(
				'user_login'    => $user_login,
				'user_password' => $password,
				'remember'      => true,
			)
		);

		if ( ! is_wp_error( $user ) ) {
			wp_set_current_user( (int) $user->ID );
		}

		return $user;
	}

	/**
	 * Get or create customer profile for a logged-in WP user.
	 */
	public function get_or_create_for_current_user(): ?object {
		$user_id = get_current_user_id();
		if ( $user_id <= 0 ) {
			return null;
		}

		$customer = $this->customers->find_by_wp_user_id( $user_id );
		if ( $customer ) {
			return $customer;
		}

		$user = wp_get_current_user();
		$id   = $this->customers->create(
			array(
				'wp_user_id' => $user_id,
				'first_name' => $user->first_name ?: $user->display_name,
				'last_name'  => $user->last_name ?: null,
				'email'      => $user->user_email,
			)
		);

		do_action( 'appointdash_after_customer_created', $id );

		return $this->customers->find( $id );
	}

	/**
	 * @return array<string,mixed>|null
	 */
	public function get_profile_for_current_user(): ?array {
		$customer = $this->get_or_create_for_current_user();
		if ( ! $customer ) {
			return null;
		}

		return $this->serialize_profile( $customer );
	}

	/**
	 * @param array<string,mixed> $data Profile fields.
	 * @return array{success:bool,profile?:array<string,mixed>,errors?:string[]}
	 */
	public function update_profile( array $data ): array {
		$customer = $this->get_or_create_for_current_user();
		if ( ! $customer ) {
			return array(
				'success' => false,
				'errors'  => array( __( 'Customer profile not found.', 'appointdash' ) ),
			);
		}

		$first_name = Sanitizer::text( (string) ( $data['first_name'] ?? '' ) );
		$last_name  = Sanitizer::text( (string) ( $data['last_name'] ?? '' ) );
		$email      = Sanitizer::email( (string) ( $data['email'] ?? '' ) );
		$phone      = Sanitizer::text( (string) ( $data['phone'] ?? '' ) );
		$timezone = Timezone::sanitize(
			Sanitizer::text( (string) ( $data['timezone'] ?? '' ) ),
			(string) ( new SettingsRepository() )->get( 'default_timezone', 'America/New_York' )
		);

		$errors = array_merge(
			Validator::required_string( $first_name, __( 'First name', 'appointdash' ) ),
			Validator::email( $email, __( 'Email', 'appointdash' ), true ),
			Validator::required_string( $phone, __( 'Phone', 'appointdash' ) )
		);

		$existing = $this->customers->find_by_email( $email );
		if ( $existing && (int) $existing->id !== (int) $customer->id ) {
			$errors[] = __( 'Another account already uses this email.', 'appointdash' );
		}

		if ( ! empty( $errors ) ) {
			return array( 'success' => false, 'errors' => $errors );
		}

		$this->customers->update_customer(
			(int) $customer->id,
			array(
				'first_name' => $first_name,
				'last_name'  => $last_name ?: null,
				'email'      => $email,
				'phone'      => $phone,
				'timezone'   => $timezone,
				'status'     => (string) ( $customer->status ?? 'active' ),
			)
		);

		$wp_user_id = (int) $customer->wp_user_id;
		if ( $wp_user_id > 0 ) {
			wp_update_user(
				array(
					'ID'           => $wp_user_id,
					'user_email'   => $email,
					'first_name'   => $first_name,
					'last_name'    => $last_name,
					'display_name' => trim( $first_name . ' ' . $last_name ),
				)
			);
		}

		$updated = $this->customers->find( (int) $customer->id );

		do_action( 'appointdash_after_customer_updated', (int) $customer->id );

		return array(
			'success' => true,
			'profile' => $this->serialize_profile( $updated ),
		);
	}

	/**
	 * Admin create: WordPress user + customer profile.
	 *
	 * @param array<string,mixed> $data first_name, last_name, email, password, phone, timezone, status, notes, send_account_email.
	 * @return array{success:bool,customer_id?:int,account_email_sent?:bool,errors?:string[]}
	 */
	public function admin_create( array $data ): array {
		$first_name         = Sanitizer::text( (string) ( $data['first_name'] ?? '' ) );
		$last_name          = Sanitizer::text( (string) ( $data['last_name'] ?? '' ) );
		$email              = Sanitizer::email( (string) ( $data['email'] ?? '' ) );
		$password           = (string) ( $data['password'] ?? '' );
		$phone              = Sanitizer::text( (string) ( $data['phone'] ?? '' ) );
		$timezone           = Sanitizer::text( (string) ( $data['timezone'] ?? '' ) );
		$status             = Sanitizer::status( $data['status'] ?? 'active', array( 'active', 'blocked' ), 'active' );
		$notes              = Sanitizer::textarea( (string) ( $data['notes'] ?? '' ) );
		$send_account_email = ! empty( $data['send_account_email'] );

		$errors = array_merge(
			Validator::required_string( $first_name, __( 'First name', 'appointdash' ) ),
			Validator::email( $email, __( 'Email', 'appointdash' ), true ),
			Validator::required_string( $phone, __( 'Phone', 'appointdash' ) )
		);

		if ( '' !== $password && strlen( $password ) < 6 ) {
			$errors[] = __( 'Password must be at least 6 characters.', 'appointdash' );
		}

		if ( '' !== $timezone ) {
			$errors = array_merge( $errors, Validator::timezone( $timezone ) );
		}

		if ( email_exists( $email ) || $this->customers->find_by_email( $email ) ) {
			$errors[] = __( 'An account with this email already exists.', 'appointdash' );
		}

		if ( ! empty( $errors ) ) {
			return array( 'success' => false, 'errors' => $errors );
		}

		// Empty password: generate a random one; customer sets theirs via the WP account email.
		if ( '' === $password ) {
			$password = wp_generate_password( 24, true, true );
		}

		$wp_user_id = $this->insert_customer_user( $email, $password, $first_name, $last_name );
		if ( is_wp_error( $wp_user_id ) ) {
			return array( 'success' => false, 'errors' => array( $wp_user_id->get_error_message() ) );
		}

		update_user_meta( (int) $wp_user_id, 'show_admin_bar_front', 'false' );
		Capabilities::mark_portal_customer( (int) $wp_user_id );

		$address = $this->sanitize_address( $data );

		$customer_id = $this->customers->create(
			array(
				'wp_user_id'     => $wp_user_id,
				'first_name'     => $first_name,
				'last_name'      => $last_name ?: null,
				'email'          => $email,
				'phone'          => $phone,
				'address_line_1' => $address['address_line_1'],
				'address_line_2' => $address['address_line_2'],
				'city'           => $address['city'],
				'state'          => $address['state'],
				'postal_code'    => $address['postal_code'],
				'country'        => $address['country'],
				'timezone'       => $timezone ?: null,
				'status'         => $status,
				'notes'          => $notes ?: null,
			)
		);

		do_action( 'appointdash_after_customer_created', $customer_id );

		$account_email_sent = false;
		if ( $send_account_email ) {
			$account_email_sent = $this->send_wp_account_setup_email( (int) $wp_user_id );
		}

		return array(
			'success'            => true,
			'customer_id'        => $customer_id,
			'account_email_sent' => $account_email_sent,
		);
	}

	/**
	 * Send the editable customer_account_setup email with a set-password link.
	 */
	public function send_wp_account_setup_email( int $wp_user_id ): bool {
		$user = get_userdata( $wp_user_id );
		if ( ! $user ) {
			return false;
		}

		$key = get_password_reset_key( $user );
		if ( is_wp_error( $key ) ) {
			return false;
		}

		$set_password_url = network_site_url(
			'wp-login.php?action=rp&key=' . rawurlencode( $key ) . '&login=' . rawurlencode( $user->user_login ),
			'login'
		);

		$customer      = $this->customers->find_by_wp_user_id( $wp_user_id );
		$settings      = new SettingsRepository();
		$business_name = (string) $settings->get( 'business_name', get_bloginfo( 'name' ) );
		$customer_name = $customer
			? trim( (string) $customer->first_name . ' ' . (string) ( $customer->last_name ?? '' ) )
			: trim( (string) $user->first_name . ' ' . (string) $user->last_name );
		if ( '' === $customer_name ) {
			$customer_name = (string) $user->display_name;
		}

		$to = $customer && ! empty( $customer->email )
			? (string) $customer->email
			: (string) $user->user_email;

		return ( new EmailService() )->send_template(
			'customer_account_setup',
			$to,
			array(
				'customer_name'     => $customer_name,
				'customer_email'    => $to,
				'business_name'     => $business_name,
				'site_name'         => (string) get_bloginfo( 'name' ),
				'set_password_url'  => $set_password_url,
				'login_url'         => wp_login_url(),
			)
		);
	}

	/**
	 * Send WordPress's default lost-password / reset email.
	 *
	 * @return array{success:bool,errors?:string[]}
	 */
	public function send_wp_password_reset_email( int $customer_id ): array {
		$customer = $this->customers->find( $customer_id );
		if ( ! $customer || (int) $customer->wp_user_id <= 0 ) {
			return array(
				'success' => false,
				'errors'  => array( __( 'Customer account not found.', 'appointdash' ) ),
			);
		}

		$user = get_userdata( (int) $customer->wp_user_id );
		if ( ! $user ) {
			return array(
				'success' => false,
				'errors'  => array( __( 'WordPress user not found for this customer.', 'appointdash' ) ),
			);
		}

		$result = retrieve_password( $user->user_login );
		if ( is_wp_error( $result ) ) {
			return array(
				'success' => false,
				'errors'  => array( $result->get_error_message() ),
			);
		}

		return array( 'success' => true );
	}

	/**
	 * Admin update customer profile (includes status and notes).
	 *
	 * @param array<string,mixed> $data Profile fields.
	 * @return array{success:bool,errors?:string[]}
	 */
	public function admin_update( int $customer_id, array $data ): array {
		$customer = $this->customers->find( $customer_id );
		if ( ! $customer ) {
			return array(
				'success' => false,
				'errors'  => array( __( 'Customer not found.', 'appointdash' ) ),
			);
		}

		$first_name = Sanitizer::text( (string) ( $data['first_name'] ?? '' ) );
		$last_name  = Sanitizer::text( (string) ( $data['last_name'] ?? '' ) );
		$email      = Sanitizer::email( (string) ( $data['email'] ?? '' ) );
		$phone      = Sanitizer::text( (string) ( $data['phone'] ?? '' ) );
		$timezone   = Sanitizer::text( (string) ( $data['timezone'] ?? '' ) );
		$status     = Sanitizer::status( $data['status'] ?? 'active', array( 'active', 'blocked' ), 'active' );
		$notes      = Sanitizer::textarea( (string) ( $data['notes'] ?? '' ) );
		$password   = (string) ( $data['password'] ?? '' );

		$errors = array_merge(
			Validator::required_string( $first_name, __( 'First name', 'appointdash' ) ),
			Validator::email( $email, __( 'Email', 'appointdash' ), true ),
			Validator::required_string( $phone, __( 'Phone', 'appointdash' ) )
		);

		if ( '' !== $timezone ) {
			$errors = array_merge( $errors, Validator::timezone( $timezone ) );
		}

		if ( '' !== $password && strlen( $password ) < 6 ) {
			$errors[] = __( 'Password must be at least 6 characters.', 'appointdash' );
		}

		$existing = $this->customers->find_by_email( $email );
		if ( $existing && (int) $existing->id !== $customer_id ) {
			$errors[] = __( 'Another account already uses this email.', 'appointdash' );
		}

		$wp_user_id = (int) $customer->wp_user_id;
		if ( $wp_user_id > 0 && ! $this->can_manage_wp_user( $wp_user_id, 'edit_user' ) ) {
			if ( '' !== $password ) {
				$errors[] = __( 'You do not have permission to change the password of the WordPress account linked to this customer.', 'appointdash' );
			}
			if ( strtolower( (string) $customer->email ) !== strtolower( $email ) ) {
				$errors[] = __( 'You do not have permission to change the email of the WordPress account linked to this customer.', 'appointdash' );
			}
		}
		if ( $wp_user_id > 0 ) {
			$email_owner = email_exists( $email );
			if ( $email_owner && (int) $email_owner !== $wp_user_id ) {
				$errors[] = __( 'Another WordPress user already uses this email.', 'appointdash' );
			}
		}

		if ( ! empty( $errors ) ) {
			return array( 'success' => false, 'errors' => $errors );
		}

		$this->customers->update_customer(
			$customer_id,
			array_merge(
				array(
					'first_name' => $first_name,
					'last_name'  => $last_name ?: null,
					'email'      => $email,
					'phone'      => $phone,
					'timezone'   => $timezone ?: null,
					'status'     => $status,
					'notes'      => $notes ?: null,
				),
				$this->sanitize_address( $data )
			)
		);

		if ( $wp_user_id > 0 && $this->can_manage_wp_user( $wp_user_id, 'edit_user' ) ) {
			$user_update = array(
				'ID'           => $wp_user_id,
				'user_email'   => $email,
				'first_name'   => $first_name,
				'last_name'    => $last_name,
				'display_name' => trim( $first_name . ' ' . $last_name ),
			);
			if ( '' !== $password ) {
				$user_update['user_pass'] = $password;
			}
			wp_update_user( $user_update );
		}

		do_action( 'appointdash_after_customer_updated', $customer_id );

		return array( 'success' => true );
	}

	/**
	 * Admin delete customer, bookings, and the linked WP user when safe.
	 *
	 * @return array{success:bool,errors?:string[]}
	 */
	public function admin_delete( int $customer_id ): array {
		$customer = $this->customers->find( $customer_id );
		if ( ! $customer ) {
			return array(
				'success' => false,
				'errors'  => array( __( 'Customer not found.', 'appointdash' ) ),
			);
		}

		$wp_user_id = (int) $customer->wp_user_id;
		$deleted    = $this->customers->delete_with_relations( $customer_id );
		if ( ! $deleted ) {
			return array(
				'success' => false,
				'errors'  => array( __( 'Unable to delete customer.', 'appointdash' ) ),
			);
		}

		if ( $wp_user_id > 0 && $this->can_delete_wp_user( $wp_user_id ) && function_exists( 'wp_delete_user' ) ) {
			wp_delete_user( $wp_user_id );
		}

		return array( 'success' => true );
	}

	/**
	 * Whether it is safe to remove the linked WordPress user.
	 */
	private function can_delete_wp_user( int $wp_user_id ): bool {
		$user = get_userdata( $wp_user_id );
		if ( ! $user ) {
			return false;
		}

		if ( (int) get_current_user_id() === $wp_user_id ) {
			return false;
		}

		if ( user_can( $user, 'manage_options' ) || user_can( $user, 'appointdash_manage_bookings' ) ) {
			return false;
		}

		if ( in_array( Capabilities::STAFF_ROLE, (array) $user->roles, true ) ) {
			return false;
		}

		if ( in_array( Capabilities::MANAGER_ROLE, (array) $user->roles, true ) ) {
			return false;
		}

		return $this->can_manage_wp_user( $wp_user_id, 'delete_user' );
	}

	/**
	 * Whether the current user may edit or delete a customer's linked WordPress account.
	 *
	 * WordPress's own edit_user / delete_user permission always decides first.
	 * Without it, a customer manager may still act on a plain customer login
	 * that AppointDash created itself: flagged with USER_META_CREATED_BY_PLUGIN
	 * and whose only role is subscriber. A subscriber who registered elsewhere
	 * and later opened the customer portal is not flagged, so it needs the
	 * WordPress permission, as does any account with another role.
	 *
	 * @param string $meta_cap 'edit_user' or 'delete_user'.
	 */
	private function can_manage_wp_user( int $wp_user_id, string $meta_cap ): bool {
		if ( current_user_can( $meta_cap, $wp_user_id ) ) {
			return true;
		}

		if ( ! current_user_can( 'appointdash_manage_customers' ) ) {
			return false;
		}

		$user = get_userdata( $wp_user_id );
		if ( ! $user ) {
			return false;
		}

		if ( is_multisite() && is_super_admin( $wp_user_id ) ) {
			return false;
		}

		if ( '1' !== (string) get_user_meta( $wp_user_id, Capabilities::USER_META_CREATED_BY_PLUGIN, true ) ) {
			return false;
		}

		$roles = array_values( (array) $user->roles );

		return array( 'subscriber' ) === $roles && ! user_can( $user, 'edit_posts' );
	}

	/**
	 * Optional postal address fields from an admin form.
	 *
	 * @param array<string,mixed> $data Raw request data.
	 * @return array{address_line_1:?string,address_line_2:?string,city:?string,state:?string,postal_code:?string,country:?string}
	 */
	private function sanitize_address( array $data ): array {
		$country = Countries::normalize( (string) ( $data['country'] ?? '' ) );

		$line = static function ( string $key ) use ( $data ): ?string {
			$value = Sanitizer::text( (string) ( $data[ $key ] ?? '' ) );
			return '' !== $value ? $value : null;
		};

		return array(
			'address_line_1' => $line( 'address_line_1' ),
			'address_line_2' => $line( 'address_line_2' ),
			'city'           => $line( 'city' ),
			'state'          => $line( 'state' ),
			'postal_code'    => $line( 'postal_code' ),
			'country'        => '' !== $country ? $country : null,
		);
	}

	/**
	 * @return array<string,mixed>
	 */
	private function serialize_profile( object $customer ): array {
		return array(
			'id'         => (int) $customer->id,
			'first_name' => (string) $customer->first_name,
			'last_name'  => (string) ( $customer->last_name ?? '' ),
			'email'      => (string) $customer->email,
			'phone'      => (string) ( $customer->phone ?? '' ),
			'timezone'   => (string) ( $customer->timezone ?? '' ),
			'display_name' => self::format_display_name( $customer ),
		);
	}

	/**
	 * Human-readable customer label for admin tables.
	 */
	public static function format_display_name( ?object $customer ): string {
		if ( ! $customer ) {
			return '—';
		}

		$name = trim( (string) ( $customer->first_name ?? '' ) . ' ' . (string) ( $customer->last_name ?? '' ) );
		if ( '' !== $name ) {
			return $name;
		}

		$email = trim( (string) ( $customer->email ?? '' ) );
		return '' !== $email ? $email : '—';
	}

	/**
	 * Create the WordPress account behind a customer.
	 *
	 * The role is always set explicitly to subscriber. wp_create_user() would
	 * use the site's "New User Default Role", and that may be a privileged role.
	 *
	 * @return int|\WP_Error New user ID or error.
	 */
	private function insert_customer_user( string $email, string $password, string $first_name, string $last_name ) {
		$user_id = wp_insert_user(
			array(
				'user_login'   => $email,
				'user_email'   => $email,
				'user_pass'    => $password,
				'first_name'   => $first_name,
				'last_name'    => $last_name,
				'display_name' => trim( $first_name . ' ' . $last_name ),
				'role'         => 'subscriber',
			)
		);

		if ( ! is_wp_error( $user_id ) ) {
			update_user_meta( (int) $user_id, Capabilities::USER_META_CREATED_BY_PLUGIN, '1' );
		}

		return $user_id;
	}
}
