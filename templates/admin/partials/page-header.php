<?php
/**
 * Page header partial.
 *
 * @var string      $title
 * @var string|null $subtitle
 * @var string|null $back_url
 * @var string|null $back_label
 * @var string|null $action_url
 * @var string|null $action_label
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- View variables are extracted into this template's scope by View::render(); they are not globals. Functions and hooks here are prefixed.

?>
<div class="appointdash-page-header">
	<div class="appointdash-page-header__main">
		<?php if ( ! empty( $back_url ) ) : ?>
			<a class="appointdash-back-link" href="<?php echo esc_url( $back_url ); ?>">&larr; <?php echo esc_html( $back_label ?? __( 'Back', 'appointdash' ) ); ?></a>
		<?php endif; ?>
		<h1 class="appointdash-page-title"><?php echo esc_html( $title ); ?></h1>
		<?php if ( ! empty( $subtitle ) ) : ?>
			<p class="appointdash-page-subtitle"><?php echo esc_html( $subtitle ); ?></p>
		<?php endif; ?>
	</div>
	<?php if ( ! empty( $action_url ) && ! empty( $action_label ) ) : ?>
		<a href="<?php echo esc_url( $action_url ); ?>" class="button button-primary appointdash-btn-primary">
			<?php if ( false !== stripos( $action_label, 'Add' ) || false !== stripos( $action_label, 'Create' ) ) : ?>
				<span class="dashicons dashicons-plus" style="font-size:16px; width:16px; height:16px; line-height:16px;"></span>
			<?php endif; ?>
			<?php echo esc_html( $action_label ); ?>
		</a>
	<?php endif; ?>
</div>
