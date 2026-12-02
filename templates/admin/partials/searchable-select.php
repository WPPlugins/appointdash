<?php
/**
 * Searchable select (same UX as timezone picker).
 *
 * @var string                                                         $name
 * @var string                                                         $id
 * @var string                                                         $selected
 * @var array<int,array{value:string,label:string}>                    $choices
 * @var string|null                                                    $class
 * @var bool                                                           $required
 * @var string|null                                                    $empty_label Optional blank option label (empty string value).
 * @var string|null                                                    $placeholder
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- View variables are extracted into this template's scope by View::render(); they are not globals. Functions and hooks here are prefixed.

$name        = (string) ( $name ?? 'select' );
$id          = (string) ( $id ?? $name );
$selected    = (string) ( $selected ?? '' );
$class       = (string) ( $class ?? 'appointdash-select' );
$required    = ! empty( $required );
$empty_label = $empty_label ?? null;
$placeholder = (string) ( $placeholder ?? __( 'Search or select…', 'appointdash' ) );
$choices     = is_array( $choices ?? null ) ? $choices : array();

$search_value = '';
if ( null !== $empty_label && '' === $selected ) {
	$search_value = (string) $empty_label;
} else {
	foreach ( $choices as $choice ) {
		if ( (string) ( $choice['value'] ?? '' ) === $selected ) {
			$search_value = (string) ( $choice['label'] ?? '' );
			break;
		}
	}
}
?>
<div class="appointdash-timezone-picker" data-appointdash-searchable-picker>
	<div class="appointdash-timezone-picker__control">
		<input
			type="text"
			class="appointdash-input appointdash-timezone-picker__search"
			id="<?php echo esc_attr( $id ); ?>_search"
			value="<?php echo esc_attr( $search_value ); ?>"
			placeholder="<?php echo esc_attr( $placeholder ); ?>"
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
			aria-label="<?php esc_attr_e( 'Open list', 'appointdash' ); ?>"
		>
			<span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span>
		</button>
	</div>
	<select
		name="<?php echo esc_attr( $name ); ?>"
		id="<?php echo esc_attr( $id ); ?>"
		class="<?php echo esc_attr( $class ); ?> appointdash-timezone-picker__select"
		<?php echo $required ? 'required' : ''; ?>
		tabindex="-1"
		aria-hidden="true"
	>
		<?php if ( null !== $empty_label ) : ?>
			<option value="" <?php selected( $selected, '' ); ?> data-label="<?php echo esc_attr( (string) $empty_label ); ?>">
				<?php echo esc_html( (string) $empty_label ); ?>
			</option>
		<?php endif; ?>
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
