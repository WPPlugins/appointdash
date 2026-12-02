<?php
/**
 * Searchable country select (ISO 3166-1 alpha-2).
 *
 * @var string      $name
 * @var string      $id
 * @var string      $selected
 * @var string|null $class
 * @var bool        $required
 * @var string|null $empty_label
 * @var string|null $places_attr Optional data-appointdash-places-field value (usually "country").
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- View variables are extracted into this template's scope by View::render(); they are not globals. Functions and hooks here are prefixed.

use AmtekBooking\Support\Countries;

$name         = (string) ( $name ?? 'country' );
$id           = (string) ( $id ?? $name );
$selected     = Countries::normalize( (string) ( $selected ?? '' ) );
$class        = (string) ( $class ?? 'appointdash-select' );
$required     = ! empty( $required );
$empty_label  = $empty_label ?? __( 'Select country…', 'appointdash' );
$places_attr  = isset( $places_attr ) ? (string) $places_attr : '';
$choices      = Countries::choices();

$search_value = '';
if ( '' !== $selected ) {
	$search_value = Countries::label( $selected );
} elseif ( '' !== (string) $empty_label ) {
	$search_value = (string) $empty_label;
}
?>
<div class="appointdash-timezone-picker" data-appointdash-searchable-picker>
	<div class="appointdash-timezone-picker__control">
		<input
			type="text"
			class="appointdash-input appointdash-timezone-picker__search"
			id="<?php echo esc_attr( $id ); ?>_search"
			value="<?php echo esc_attr( $search_value ); ?>"
			placeholder="<?php esc_attr_e( 'Search or select country…', 'appointdash' ); ?>"
			autocomplete="off"
			spellcheck="false"
			role="combobox"
			aria-autocomplete="list"
			aria-controls="<?php echo esc_attr( $id ); ?>_list"
			aria-expanded="false"
			aria-haspopup="listbox"
		/>
		<button
			type="button"
			class="appointdash-timezone-picker__toggle"
			tabindex="-1"
			aria-label="<?php esc_attr_e( 'Open country list', 'appointdash' ); ?>"
		>
			<span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span>
		</button>
	</div>
	<select
		name="<?php echo esc_attr( $name ); ?>"
		id="<?php echo esc_attr( $id ); ?>"
		class="<?php echo esc_attr( $class ); ?> appointdash-timezone-picker__select"
		<?php echo $required ? 'required' : ''; ?>
		<?php echo '' !== $places_attr ? 'data-appointdash-places-field="' . esc_attr( $places_attr ) . '"' : ''; ?>
		tabindex="-1"
		aria-hidden="true"
	>
		<option value="" <?php selected( $selected, '' ); ?> data-label="<?php echo esc_attr( (string) $empty_label ); ?>">
			<?php echo esc_html( (string) $empty_label ); ?>
		</option>
		<?php foreach ( $choices as $choice ) : ?>
			<option
				value="<?php echo esc_attr( (string) $choice['value'] ); ?>"
				<?php selected( $selected, (string) $choice['value'] ); ?>
				data-label="<?php echo esc_attr( (string) $choice['label'] ); ?>"
			>
				<?php echo esc_html( (string) $choice['label'] ); ?>
			</option>
		<?php endforeach; ?>
	</select>
	<ul
		id="<?php echo esc_attr( $id ); ?>_list"
		class="appointdash-timezone-picker__list"
		role="listbox"
		hidden
	></ul>
</div>
