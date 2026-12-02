<?php
/**
 * Currency select partial.
 *
 * @var string              $name
 * @var string              $id
 * @var string              $selected
 * @var array<string,string> $currencies
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- View variables are extracted into this template's scope by View::render(); they are not globals. Functions and hooks here are prefixed.

?>
<select name="<?php echo esc_attr( $name ); ?>" id="<?php echo esc_attr( $id ); ?>" class="appointdash-select">
	<?php foreach ( $currencies as $code => $label ) : ?>
		<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $selected, $code ); ?>><?php echo esc_html( $label ); ?></option>
	<?php endforeach; ?>
</select>
