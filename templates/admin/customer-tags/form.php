<?php
/**
 * Customer tag add/edit template.
 *
 * @var string      $action
 * @var object|null $item
 * @var string      $notice
 * @var string[]    $errors
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- View variables are extracted into this template's scope by View::render(); they are not globals. Functions and hooks here are prefixed.

use AmtekBooking\Admin\View;

$is_edit     = 'edit' === $action && $item;
$color_value = $is_edit && ! empty( $item->color ) ? (string) $item->color : '#0f766e';
if ( ! preg_match( '/^#([A-Fa-f0-9]{3}|[A-Fa-f0-9]{6})$/', $color_value ) ) {
	$color_value = '#0f766e';
}
// Normalize 3-digit hex for <input type="color">.
if ( 4 === strlen( $color_value ) ) {
	$color_value = '#' . $color_value[1] . $color_value[1] . $color_value[2] . $color_value[2] . $color_value[3] . $color_value[3];
}
?>
<div class="wrap appointdash-admin-wrap">
	<?php
	View::partial(
		'page-header',
		array(
			'title'      => $is_edit ? __( 'Edit Tag', 'appointdash' ) : __( 'Add Tag', 'appointdash' ),
			'subtitle'   => __( 'Admin-only labels for grouping customers.', 'appointdash' ),
			'back_url'   => admin_url( 'admin.php?page=appointdash-customer-tags' ),
			'back_label' => __( 'All tags', 'appointdash' ),
		)
	);
	View::partial( 'notices', compact( 'notice', 'errors' ) );
	?>

	<form method="post" class="appointdash-form" id="appointdash-tag-form">
		<?php wp_nonce_field( 'appointdash_tag_save', 'appointdash_tag_nonce' ); ?>
		<input type="hidden" name="appointdash_tag_save" value="1" />
		<input type="hidden" name="tag_id" value="<?php echo esc_attr( $is_edit ? (string) $item->id : '0' ); ?>" />

		<div class="appointdash-layout">
			<div class="appointdash-layout__main">
				<div class="appointdash-card">
					<div class="appointdash-card__header"><h2><?php esc_html_e( 'Tag details', 'appointdash' ); ?></h2></div>
					<div class="appointdash-card__body">
						<div class="appointdash-field">
							<label for="name"><?php esc_html_e( 'Tag name', 'appointdash' ); ?> <span class="appointdash-required">*</span></label>
							<input name="name" id="name" type="text" class="appointdash-input appointdash-input--lg" value="<?php echo esc_attr( $is_edit ? (string) $item->name : '' ); ?>" required placeholder="<?php esc_attr_e( 'e.g. VIP', 'appointdash' ); ?>" />
						</div>

						<div class="appointdash-field">
							<label for="color"><?php esc_html_e( 'Color', 'appointdash' ); ?></label>
							<div class="appointdash-color-field">
								<input name="color" id="color" type="color" class="appointdash-color-picker" value="<?php echo esc_attr( $color_value ); ?>" />
								<span class="appointdash-tag-chip" id="appointdash-tag-color-preview" style="--appointdash-tag-color: <?php echo esc_attr( $color_value ); ?>;">
									<?php esc_html_e( 'Preview', 'appointdash' ); ?>
								</span>
							</div>
							<p class="appointdash-help"><?php esc_html_e( 'Used for tag badges in admin lists and booking detail.', 'appointdash' ); ?></p>
						</div>
					</div>
				</div>
			</div>

			<div class="appointdash-layout__side">
				<div class="appointdash-card">
					<div class="appointdash-card__header"><h2><?php esc_html_e( 'Save', 'appointdash' ); ?></h2></div>
					<div class="appointdash-card__body">
						<button type="submit" class="button button-primary appointdash-btn-primary appointdash-btn-block">
							<?php echo $is_edit ? esc_html__( 'Update Tag', 'appointdash' ) : esc_html__( 'Create Tag', 'appointdash' ); ?>
						</button>
					</div>
				</div>
			</div>
		</div>
	</form>
</div>
