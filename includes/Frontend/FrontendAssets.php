<?php
/**
 * Frontend asset loader.
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Frontend;

use AmtekBooking\Database\Repositories\SettingsRepository;
use AmtekBooking\Support\Labels;
use AmtekBooking\Support\Countries;
use AmtekBooking\Support\ThemeColor;
use AmtekBooking\Support\Timezone;
use AmtekBooking\Support\WidgetAppearance;
use AmtekBooking\Rest\RestServiceProvider;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class FrontendAssets {

	private static bool $enqueue = false;

	private static bool $enqueued = false;

	public static function mark_for_enqueue(): void {
		self::$enqueue = true;
	}

	public function register(): void {
		add_action( 'wp_enqueue_scripts', array( $this, 'maybe_enqueue' ) );
		add_action( 'wp_footer', array( $this, 'maybe_enqueue' ), 1 );
	}

	public function maybe_enqueue(): void {
		if ( ! self::$enqueue || self::$enqueued ) {
			return;
		}

		self::$enqueued = true;

		$settings          = new SettingsRepository();
		$default_timezone  = (string) $settings->get( 'default_timezone', 'America/New_York' );
		if ( '' === $default_timezone ) {
			$default_timezone = 'America/New_York';
		}

		wp_enqueue_style(
			'appointdash-fonts',
			APPOINTDASH_ASSETS_URL . 'frontend/css/fonts.css',
			array(),
			APPOINTDASH_VERSION
		);

		wp_enqueue_style(
			'appointdash-widget',
			APPOINTDASH_ASSETS_URL . 'frontend/css/widget.css',
			array( 'appointdash-fonts' ),
			APPOINTDASH_VERSION
		);
		wp_add_inline_style( 'appointdash-widget', ThemeColor::inline_css() );

		$widget_js = APPOINTDASH_PLUGIN_DIR . 'assets/frontend/js/widget.js';
		$widget_ver = APPOINTDASH_VERSION . '.' . ( is_readable( $widget_js ) ? (string) filemtime( $widget_js ) : '0' );

		wp_enqueue_script(
			'appointdash-widget',
			APPOINTDASH_ASSETS_URL . 'frontend/js/widget.js',
			array(),
			$widget_ver,
			true
		);

		wp_localize_script(
			'appointdash-widget',
			'appointdashWidget',
			array(
				'restUrl'         => esc_url_raw( rest_url( RestServiceProvider::NAMESPACE ) ),
				'nonce'           => wp_create_nonce( 'wp_rest' ),
				// WordPress core's own rest-nonce action: after sign-in, the widget asks it
				// for a REST nonce that belongs to the new session.
				'ajaxUrl'         => admin_url( 'admin-ajax.php' ),
				'loginUrl'        => wp_login_url( get_permalink() ),
				'logoutUrl'       => wp_logout_url( get_permalink() ),
				'lostPasswordUrl' => wp_lostpassword_url( get_permalink() ?: home_url( '/' ) ),
				'timezone'        => $default_timezone,
				'timezones'       => Timezone::choices(),
				'countries'       => Countries::choices(),
				'features'        => self::widget_features(),
				'paymentRequired' => (bool) $settings->get( 'customer_payment_required', 0 ),
				// Fallback target for the success screen's "Pay later" button when the shortcode
				// carries no dashboard_page attribute — the "Back to site" link setting is
				// normally already pointed at the page holding the customer dashboard.
				'dashboardUrl'    => esc_url_raw( (string) $settings->get( 'payment_return_url', '' ) ),
				'stepOrder'       => WidgetAppearance::current_step_order(),
				'conversionTracking' => (string) $settings->get( 'conversion_tracking_code', '' ),
				'i18n'            => array(
					'loading'            => __( 'Loading…', 'appointdash' ),
					'submitting'         => __( 'Submitting…', 'appointdash' ),
					'loadingTimes'       => __( 'Finding available times…', 'appointdash' ),
					'loadingServices'    => sprintf(
						/* translators: %s: configured service plural label (lowercase) */
						__( 'Loading %s…', 'appointdash' ),
						Labels::plural_lower( 'service' )
					),
					'loadingStaff'       => sprintf(
						/* translators: %s: configured staff plural label (lowercase) */
						__( 'Loading %s…', 'appointdash' ),
						Labels::plural_lower( 'staff' )
					),
					'search'             => __( 'Search…', 'appointdash' ),
					'noResults'          => __( 'No results found.', 'appointdash' ),
					'selectLocation'     => sprintf(
						/* translators: %s: configured location singular label (lowercase) */
						__( 'Select a %s', 'appointdash' ),
						Labels::singular_lower( 'location' )
					),
					'selectLocationHint' => __( 'Choose where you would like to book.', 'appointdash' ),
					'selectService'      => sprintf(
						/* translators: %s: configured service singular label (lowercase) */
						__( 'Select a %s', 'appointdash' ),
						Labels::singular_lower( 'service' )
					),
					'selectServiceHint'  => __( 'Pick the service you need.', 'appointdash' ),
					'selectStaff'        => sprintf(
						/* translators: %s: configured staff singular label (lowercase) */
						__( 'Select a %s', 'appointdash' ),
						Labels::singular_lower( 'staff' )
					),
					'selectStaffHint'    => __( 'Choose who you would like to see.', 'appointdash' ),
					'selectDate'         => __( 'Date', 'appointdash' ),
					'selectTime'         => __( 'Select a time', 'appointdash' ),
					'location'           => Labels::singular( 'location' ),
					'service'            => Labels::singular( 'service' ),
					'staff'              => Labels::singular( 'staff' ),
					'date'               => __( 'Date', 'appointdash' ),
					'time'               => __( 'Time', 'appointdash' ),
					'selectDateTime'     => __( 'Select date & time', 'appointdash' ),
					'selectDateTimeHint' => __( 'Pick a day, then choose an available time.', 'appointdash' ),
					'pickDateFirst'      => __( 'Pick a date to see available times.', 'appointdash' ),
					'bookByService'      => sprintf(
						/* translators: %s: configured service singular label */
						__( 'Book by %s', 'appointdash' ),
						Labels::singular( 'service' )
					),
					'bookByStaff'        => sprintf(
						/* translators: %s: configured staff singular label */
						__( 'Book by %s', 'appointdash' ),
						Labels::singular( 'staff' )
					),
					'next'               => __( 'Next', 'appointdash' ),
					'back'               => __( 'Back', 'appointdash' ),
					'confirm'            => __( 'Confirm Booking', 'appointdash' ),
					'confirmHint'        => __( 'Review your details, then submit your booking request.', 'appointdash' ),
					'requestBooking'     => __( 'Request booking', 'appointdash' ),
					'confirmBooking'     => __( 'Confirm booking', 'appointdash' ),
					'loginRequired'      => __( 'Sign in to book', 'appointdash' ),
					'authHint'           => __( 'Create an account or log in before selecting your appointment.', 'appointdash' ),
					'loginRedirectHint'  => __( 'Enter your email and password to continue.', 'appointdash' ),
					'register'           => __( 'Register', 'appointdash' ),
					'login'              => __( 'Log in', 'appointdash' ),
					'logout'             => __( 'Log out', 'appointdash' ),
					'bookingSuccessTitle'=> __( 'Booking requested', 'appointdash' ),
					'bookingSuccess'     => __( 'Your booking request has been submitted and is pending approval.', 'appointdash' ),
					'bookingSuccessNext' => __( 'You will receive an email once it is reviewed.', 'appointdash' ),
					'bookingConfirmedTitle' => __( 'Booking confirmed', 'appointdash' ),
					'bookingConfirmed'   => __( 'Your booking has been confirmed.', 'appointdash' ),
					'bookingConfirmedNext' => __( 'A confirmation email is on its way.', 'appointdash' ),
					'confirmedBadge'     => __( 'Confirmed', 'appointdash' ),
					'pendingApproval'    => __( 'Pending approval', 'appointdash' ),
					'error'              => __( 'Something went wrong. Please try again.', 'appointdash' ),
					'noSlots'            => __( 'No available times for this date.', 'appointdash' ),
					/* translators: %d: number of remaining places in a group session */
					'placesLeft'         => __( '%d left', 'appointdash' ),
					'lastPlace'          => __( 'Last place', 'appointdash' ),
					'groupSession'       => __( 'Group session', 'appointdash' ),
					'seatsTitle'         => __( 'How many places?', 'appointdash' ),
					/* translators: %d: maximum places this customer may book */
					'seatsHint'          => __( 'You can book up to %d places in this session.', 'appointdash' ),
					'seatsIncrease'      => __( 'More places', 'appointdash' ),
					'seatsDecrease'      => __( 'Fewer places', 'appointdash' ),
					'places'             => __( 'Places', 'appointdash' ),
					'viewDetails'        => __( 'Details', 'appointdash' ),
					'bookingDetails'     => __( 'Booking details', 'appointdash' ),
					'reference'          => __( 'Reference', 'appointdash' ),
					/* translators: %d: appointment length in minutes */
					'minutesShort'       => __( '%d min', 'appointdash' ),
					'status'             => __( 'Status', 'appointdash' ),
					'balanceDueLabel'    => __( 'Balance due', 'appointdash' ),
					'joinOnline'         => __( 'Join online session', 'appointdash' ),
					'total'              => __( 'Total', 'appointdash' ),
					'firstName'          => __( 'First name', 'appointdash' ),
					'lastName'           => __( 'Last name', 'appointdash' ),
					'email'              => __( 'Email', 'appointdash' ),
					'password'           => __( 'Password', 'appointdash' ),
					'confirmPassword'    => __( 'Confirm password', 'appointdash' ),
					'passwordMismatch'   => __( 'Passwords do not match.', 'appointdash' ),
					'forgotPassword'     => __( 'Forgot password?', 'appointdash' ),
					'resetPassword'      => __( 'Reset password', 'appointdash' ),
					'resetPasswordHint'  => __( 'We’ll email you a link to choose a new password.', 'appointdash' ),
					'required'           => __( 'Required', 'appointdash' ),
					'phone'              => __( 'Phone', 'appointdash' ),
					'timezone'           => __( 'Timezone', 'appointdash' ),
					'timezoneDefaultHint'=> __( 'Pre-selected from the business default timezone. Change it if you are in a different region.', 'appointdash' ),
					'searchTimezone'     => __( 'Search or select timezone…', 'appointdash' ),
					'openTimezoneList'   => __( 'Open timezone list', 'appointdash' ),
					'note'               => __( 'Notes (optional)', 'appointdash' ),
					'notePlaceholder'    => __( 'Anything we should know?', 'appointdash' ),
					'duration'           => __( 'Duration', 'appointdash' ),
					'chooseLength'       => __( 'How long?', 'appointdash' ),
					/* translators: %s: a formatted price, e.g. $60.00 */
					'priceFrom'          => __( 'from %s', 'appointdash' ),
					/* translators: %d: how many lengths a service is offered at */
					'severalLengths'     => __( '%d lengths', 'appointdash' ),
					'min'                => __( 'min', 'appointdash' ),
					'price'              => __( 'Price', 'appointdash' ),
					'stepAccount'        => __( 'Account', 'appointdash' ),
					'stepLocation'       => Labels::singular( 'location' ),
					'stepService'        => Labels::singular( 'service' ),
					'stepStaff'          => Labels::singular( 'staff' ),
					'stepDateTime'       => __( 'Date & Time', 'appointdash' ),
					'stepDetails'        => __( 'Account', 'appointdash' ),
					'stepConfirm'        => __( 'Confirm', 'appointdash' ),
					'bookingSteps'       => __( 'Booking steps', 'appointdash' ),
					'yourSelection'      => __( 'Your selection', 'appointdash' ),
					'selectionEmpty'     => __( 'Nothing selected yet', 'appointdash' ),
					'prevMonth'          => __( 'Previous month', 'appointdash' ),
					'nextMonth'          => __( 'Next month', 'appointdash' ),
					'myDashboard'        => __( 'My appointments', 'appointdash' ),
					'home'               => __( 'Home', 'appointdash' ),
					'profile'            => __( 'Profile', 'appointdash' ),
					'bookings'           => __( 'All bookings', 'appointdash' ),
					'saveProfile'        => __( 'Save changes', 'appointdash' ),
					'profileSaved'       => __( 'Profile updated.', 'appointdash' ),
					'welcomeBack'        => __( 'Welcome back', 'appointdash' ),
					'nextAppointment'    => __( 'Your next appointment', 'appointdash' ),
					'noNextAppointment'  => __( 'No upcoming appointment yet.', 'appointdash' ),
					'noNextHint'         => __( 'When you book, it will show up here.', 'appointdash' ),
					'withStaff'          => __( 'with', 'appointdash' ),
					'upcomingBookings'   => __( 'Coming up', 'appointdash' ),
					'pastBookings'       => __( 'Past', 'appointdash' ),
					'noUpcoming'         => __( 'Nothing else scheduled.', 'appointdash' ),
					'noPast'             => __( 'No past bookings yet.', 'appointdash' ),
					'profileHint'        => __( 'Keep your details up to date for confirmations.', 'appointdash' ),
					'cancel'             => __( 'Cancel', 'appointdash' ),
					'cancelConfirm'      => __( 'Cancel this booking?', 'appointdash' ),
					'cancelling'         => __( 'Cancelling…', 'appointdash' ),
					'cancellingPleaseWait' => __( 'Please wait while we cancel your appointments.', 'appointdash' ),
					'confirmYes'         => __( 'Yes', 'appointdash' ),
					'requestReschedule'  => __( 'Reschedule', 'appointdash' ),
					'rescheduleTitle'    => __( 'Choose a new date & time', 'appointdash' ),
					'rescheduleHint'     => __( 'Pick a new slot for this appointment.', 'appointdash' ),
					'submitReschedule'   => __( 'Submit reschedule', 'appointdash' ),
					'reschedulePending'  => __( 'Reschedule request sent for approval.', 'appointdash' ),
					'rescheduleApproved' => __( 'Your booking has been rescheduled.', 'appointdash' ),
					'rescheduleAwaiting' => __( 'Reschedule pending', 'appointdash' ),
					'rescheduleRequestedTo' => __( 'Requested', 'appointdash' ),
					'close'              => __( 'Close', 'appointdash' ),
					'portalLoginHint'    => __( 'Sign in to see your appointments and update your profile.', 'appointdash' ),
					'accountDetails'     => __( 'Account details', 'appointdash' ),
					'bookNewAppointment' => __( 'Book new appointment', 'appointdash' ),
					'goToDashboard'      => __( 'Go to dashboard', 'appointdash' ),
					'payNow'             => __( 'Pay now', 'appointdash' ),
					'payLater'           => __( 'Pay later', 'appointdash' ),
					'payLaterNote'       => __( 'No problem — your booking is saved. You can pay from your bookings any time before the appointment.', 'appointdash' ),
					'payRemaining'       => __( 'Pay remaining balance', 'appointdash' ),
					'paying'             => __( 'Opening checkout…', 'appointdash' ),
					'paymentDue'         => __( 'Payment due', 'appointdash' ),
					'confirmAndPay'      => __( 'Confirm & pay', 'appointdash' ),
					'paymentRequiredHint' => __( 'You can pay now on the next step, or pay later from your dashboard.', 'appointdash' ),
					'choosePaymentMethod' => __( "Choose how you'd like to pay:", 'appointdash' ),
					'paymentRequiredChoose' => __( 'Pay now to complete your booking, or pay later from your dashboard.', 'appointdash' ),
					/* translators: %s: payment gateway name, e.g. Stripe */
					'payWithGateway'     => __( 'Pay with %s', 'appointdash' ),
					/* translators: %s: formatted remaining amount, e.g. $50.00 */
					'balanceDue'          => __( 'Balance due: %s', 'appointdash' ),
					/* translators: 1: formatted remaining amount, 2: formatted total price */
					'balanceRemainingOfTotal' => __( '%1$s due of %2$s total', 'appointdash' ),
					/* translators: %s: formatted deposit amount */
					'depositDueBadge'    => __( '%s deposit due', 'appointdash' ),
					/* translators: 1: formatted deposit amount, 2: formatted total price */
					'depositChoiceCopy'  => __( 'A deposit of %1$s (of %2$s total) is required to confirm this booking. You can also pay the full amount now.', 'appointdash' ),
					/* translators: 1: formatted deposit amount, 2: formatted total price */
					'modalDepositAmount' => __( 'Paying deposit: %1$s (of %2$s total)', 'appointdash' ),
					/* translators: %s: formatted total price */
					'modalFullAmount'    => __( 'Paying in full: %s', 'appointdash' ),
					/* translators: %s: formatted total price */
					'payInFullInstead'   => __( 'Pay in full instead (%s)', 'appointdash' ),
					'payInFull'          => __( 'Pay in full instead', 'appointdash' ),
					'addressLine1'       => __( 'Address line 1', 'appointdash' ),
					'addressLine2'       => __( 'Address line 2', 'appointdash' ),
					'addressCity'        => __( 'City', 'appointdash' ),
					'addressState'       => __( 'State / Province', 'appointdash' ),
					'addressPostal'      => __( 'Postal code', 'appointdash' ),
					'addressCountry'     => __( 'Country', 'appointdash' ),
					'addressPlacesHint'  => __( 'Start typing to search with Google Places.', 'appointdash' ),
					'searchCountry'      => __( 'Search or select country…', 'appointdash' ),
					'openCountryList'    => __( 'Open country list', 'appointdash' ),
					'selectCountry'      => __( 'Select country…', 'appointdash' ),
				),
			)
		);

	}

	/**
	 * Booking-widget capabilities, as the front-end script sees them.
	 *
	 * This plugin reports only what it implements; an add-on announces its own
	 * here and ships the script that acts on them.
	 *
	 * @return array<string,bool>
	 */
	private static function widget_features(): array {
		$features = array(
			'customerReschedule' => true,
		);

		/**
		 * Capabilities advertised to the booking widget.
		 *
		 * @param array<string,bool> $features Capability flag by name.
		 */
		return array_map( 'boolval', (array) apply_filters( 'appointdash_widget_features', $features ) );
	}

}
