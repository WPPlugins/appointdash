<?php
/**
 * Address field block for admin forms (with optional Places autocomplete).
 *
 * @var object|null $item Object Existing row with address_* / city / state / postal_code / country.
 * @var string      $id_prefix Optional id/name prefix (default empty — uses address_line_1 etc.).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- View variables are extracted into this template's scope by View::render(); they are not globals. Functions and hooks here are prefixed.

use AmtekBooking\Admin\View;

$item      = $item ?? null;
$id_prefix = isset( $id_prefix ) ? (string) $id_prefix : '';

$val = static function ( string $key ) use ( $item ): string {
	if ( ! $item || ! isset( $item->{$key} ) ) {
		return '';
	}
	return (string) $item->{$key};
};

$fid = static function ( string $name ) use ( $id_prefix ): string {
	return '' === $id_prefix ? $name : $id_prefix . '_' . $name;
};
?>
<div class="appointdash-address-fields" data-appointdash-places="1">
	<div class="appointdash-field-row">
		<div class="appointdash-field">
			<label for="<?php echo esc_attr( $fid( 'address_line_1' ) ); ?>"><?php esc_html_e( 'Address line 1', 'appointdash' ); ?></label>
			<input
				name="<?php echo esc_attr( $fid( 'address_line_1' ) ); ?>"
				id="<?php echo esc_attr( $fid( 'address_line_1' ) ); ?>"
				type="text"
				class="appointdash-input"
				autocomplete="street-address"
				data-appointdash-places-field="line1"
				value="<?php echo esc_attr( $val( 'address_line_1' ) ); ?>"
			/>
			<p class="appointdash-help appointdash-address-fields__places-hint" hidden>
				<?php esc_html_e( 'Start typing to search with Google Places.', 'appointdash' ); ?>
			</p>
		</div>
		<div class="appointdash-field">
			<label for="<?php echo esc_attr( $fid( 'address_line_2' ) ); ?>"><?php esc_html_e( 'Address line 2', 'appointdash' ); ?></label>
			<input
				name="<?php echo esc_attr( $fid( 'address_line_2' ) ); ?>"
				id="<?php echo esc_attr( $fid( 'address_line_2' ) ); ?>"
				type="text"
				class="appointdash-input"
				data-appointdash-places-field="line2"
				value="<?php echo esc_attr( $val( 'address_line_2' ) ); ?>"
			/>
		</div>
	</div>

	<div class="appointdash-field-row">
		<div class="appointdash-field">
			<label for="<?php echo esc_attr( $fid( 'city' ) ); ?>"><?php esc_html_e( 'City', 'appointdash' ); ?></label>
			<input
				name="<?php echo esc_attr( $fid( 'city' ) ); ?>"
				id="<?php echo esc_attr( $fid( 'city' ) ); ?>"
				type="text"
				class="appointdash-input"
				data-appointdash-places-field="city"
				value="<?php echo esc_attr( $val( 'city' ) ); ?>"
			/>
		</div>
		<div class="appointdash-field">
			<label for="<?php echo esc_attr( $fid( 'state' ) ); ?>"><?php esc_html_e( 'State / Province', 'appointdash' ); ?></label>
			<input
				name="<?php echo esc_attr( $fid( 'state' ) ); ?>"
				id="<?php echo esc_attr( $fid( 'state' ) ); ?>"
				type="text"
				class="appointdash-input"
				data-appointdash-places-field="state"
				value="<?php echo esc_attr( $val( 'state' ) ); ?>"
			/>
		</div>
	</div>

	<div class="appointdash-field-row">
		<div class="appointdash-field">
			<label for="<?php echo esc_attr( $fid( 'postal_code' ) ); ?>"><?php esc_html_e( 'Postal code', 'appointdash' ); ?></label>
			<input
				name="<?php echo esc_attr( $fid( 'postal_code' ) ); ?>"
				id="<?php echo esc_attr( $fid( 'postal_code' ) ); ?>"
				type="text"
				class="appointdash-input"
				data-appointdash-places-field="postal"
				value="<?php echo esc_attr( $val( 'postal_code' ) ); ?>"
			/>
		</div>
		<div class="appointdash-field">
			<label for="<?php echo esc_attr( $fid( 'country' ) ); ?>"><?php esc_html_e( 'Country', 'appointdash' ); ?></label>
			<?php
			View::partial(
				'country-select',
				array(
					'name'        => $fid( 'country' ),
					'id'          => $fid( 'country' ),
					'selected'    => $val( 'country' ),
					'places_attr' => 'country',
					'empty_label' => __( 'Select country…', 'appointdash' ),
				)
			);
			?>
		</div>
	</div>
</div>
