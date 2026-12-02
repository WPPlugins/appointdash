<?php
/**
 * Customer tags list template.
 *
 * @var object[]       $tags
 * @var array<int,int> $customer_counts
 * @var array          $filters
 * @var string         $notice
 * @var string[]       $errors
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- View variables are extracted into this template's scope by View::render(); they are not globals. Functions and hooks here are prefixed.

use AmtekBooking\Admin\View;

$current_search = $filters['search'] ?? '';
?>
<div class="wrap appointdash-admin-wrap">
	<?php
	View::partial(
		'page-header',
		array(
			'title'    => __( 'Customer Tags', 'appointdash' ),
			'subtitle' => __( 'Labels like VIP, New, or Returning for filtering customers in admin.', 'appointdash' ),
		)
	);
	View::partial( 'notices', array( 'notice' => $notice, 'errors' => $errors ?? array() ) );
	?>

	<div class="appointdash-table-card">
		<form method="get" id="appointdash-tags-list-form">
			<input type="hidden" name="page" value="appointdash-customer-tags" />

			<div class="appointdash-table-controls">
				<div class="appointdash-table-controls-left">
					<div class="appointdash-search-wrap">
						<span class="appointdash-search-icon dashicons dashicons-search"></span>
						<input type="text" name="search" class="appointdash-input" value="<?php echo esc_attr( $current_search ); ?>" placeholder="<?php esc_attr_e( 'Search tags…', 'appointdash' ); ?>" />
					</div>
				</div>
				<div class="appointdash-table-controls-right">
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=appointdash-customers' ) ); ?>" class="button appointdash-btn-outline">
						<?php esc_html_e( 'Customers', 'appointdash' ); ?>
					</a>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=appointdash-customer-tags&action=add' ) ); ?>" class="button button-primary appointdash-btn-primary appointdash-btn-success">
						<span class="dashicons dashicons-plus" style="font-size:16px; width:16px; height:16px; line-height:16px;"></span>
						<?php esc_html_e( 'New tag…', 'appointdash' ); ?>
					</a>
				</div>
			</div>
		</form>

		<?php if ( empty( $tags ) ) : ?>
			<div class="appointdash-empty-state" style="border: none; margin: 0; border-top: 1px solid var(--appointdash-border);">
				<div class="appointdash-empty-state__icon dashicons dashicons-tag"></div>
				<h2><?php esc_html_e( 'No tags yet', 'appointdash' ); ?></h2>
				<p><?php esc_html_e( 'Create tags such as VIP, New, or Returning, then assign them on customer edit screens.', 'appointdash' ); ?></p>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=appointdash-customer-tags&action=add' ) ); ?>" class="button button-primary appointdash-btn-primary"><?php esc_html_e( 'Add Tag', 'appointdash' ); ?></a>
			</div>
		<?php else : ?>
			<table class="appointdash-table">
				<thead>
					<tr>
						<th style="width: 40px;"></th>
						<th><?php esc_html_e( 'Name', 'appointdash' ); ?></th>
						<th><?php esc_html_e( 'Customers', 'appointdash' ); ?></th>
						<th class="appointdash-table__actions"><?php esc_html_e( 'Actions', 'appointdash' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $tags as $tag ) : ?>
						<?php $count = (int) ( $customer_counts[ (int) $tag->id ] ?? 0 ); ?>
						<tr>
							<td style="text-align: center;">
								<?php if ( ! empty( $tag->color ) ) : ?>
									<span class="appointdash-status-dot" style="background: <?php echo esc_attr( (string) $tag->color ); ?>;"></span>
								<?php else : ?>
									<span class="appointdash-status-dot appointdash-status-dot--blue"></span>
								<?php endif; ?>
							</td>
							<td>
								<strong><?php echo esc_html( (string) $tag->name ); ?></strong>
							</td>
							<td>
								<?php if ( $count > 0 ) : ?>
									<a class="appointdash-link" href="<?php echo esc_url( admin_url( 'admin.php?page=appointdash-customers&tag_id=' . (int) $tag->id ) ); ?>">
										<?php echo esc_html( (string) $count ); ?>
									</a>
								<?php else : ?>
									<?php echo esc_html( (string) $count ); ?>
								<?php endif; ?>
							</td>
							<td class="appointdash-table__actions">
								<a class="appointdash-action-btn" href="<?php echo esc_url( admin_url( 'admin.php?page=appointdash-customer-tags&action=edit&id=' . (int) $tag->id ) ); ?>" title="<?php esc_attr_e( 'Edit', 'appointdash' ); ?>">
									<span class="dashicons dashicons-edit"></span>
								</a>
								<a class="appointdash-action-btn appointdash-action-btn--danger" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=appointdash-customer-tags&action=delete&id=' . (int) $tag->id ), 'appointdash_delete_tag_' . (int) $tag->id ) ); ?>" data-confirm="<?php echo esc_attr( __( 'Delete this tag? It will be removed from all customers.', 'appointdash' ) ); ?>" title="<?php esc_attr_e( 'Delete', 'appointdash' ); ?>">
									<span class="dashicons dashicons-trash"></span>
								</a>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
	</div>

	<div class="appointdash-modal-overlay" id="appointdash-delete-confirm-modal">
		<div class="appointdash-modal-card">
			<p class="appointdash-modal-message" id="appointdash-delete-confirm-message"></p>
			<div class="appointdash-modal-buttons">
				<a href="#" class="button button-primary appointdash-btn-primary appointdash-btn-danger" id="appointdash-delete-confirm-yes"><?php esc_html_e( 'Yes, delete', 'appointdash' ); ?></a>
				<button type="button" class="button appointdash-btn-outline" id="appointdash-delete-confirm-cancel"><?php esc_html_e( 'Cancel', 'appointdash' ); ?></button>
			</div>
		</div>
	</div>
</div>
