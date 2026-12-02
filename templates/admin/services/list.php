<?php
/**
 * Services list template.
 *
 * @var object[] $services
 * @var array    $filters
 * @var string   $notice
 * @var string[] $errors
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- View variables are extracted into this template's scope by View::render(); they are not globals. Functions and hooks here are prefixed.

use AmtekBooking\Admin\View;

$current_search   = $filters['search'] ?? '';
$current_status   = $filters['status'] ?? '';
$filters_open     = '' !== (string) $current_status || '' !== (string) $current_search;
$current_sort      = $filters['sort_by'] ?? 'sort_order';
$current_order     = $filters['order'] ?? 'asc';
$errors            = $errors ?? array();

function appointdash_service_sort_url( string $field, string $current_sort, string $current_order ): string {
	$order = 'asc';
	if ( $current_sort === $field && 'asc' === $current_order ) {
		$order = 'desc';
	}
	return add_query_arg(
		array(
			'sort_by' => $field,
			'order'   => $order,
		)
	);
}

function appointdash_service_sort_class( string $field, string $current_sort, string $current_order ): string {
	if ( $current_sort !== $field ) {
		return 'appointdash-sort-link';
	}
	return 'appointdash-sort-link is-sorted is-' . $current_order;
}

function appointdash_service_sort_icon( string $field, string $current_sort, string $current_order ): string {
	return '<span class="appointdash-sort-arrow">&#8645;</span>';
}
?>
<div class="wrap appointdash-admin-wrap">
	<?php
	View::partial(
		'page-header',
		array(
			'title'    => __( 'Services', 'appointdash' ),
			'subtitle' => __( 'Bookable services customers can choose from.', 'appointdash' ),
		)
	);
	View::partial( 'notices', array( 'notice' => $notice, 'errors' => $errors ) );
	?>

	<div class="appointdash-table-card">
		<form method="get" id="appointdash-services-list-form">
			<input type="hidden" name="page" value="appointdash-services" />

			<!-- Integrated Controls Row -->
			<div class="appointdash-table-controls">
				<div class="appointdash-table-controls-left">
					<div class="appointdash-search-wrap">
						<span class="appointdash-search-icon dashicons dashicons-search"></span>
						<input type="text" name="search" class="appointdash-input" value="<?php echo esc_attr( $current_search ); ?>" placeholder="<?php esc_attr_e( 'Quick search by title…', 'appointdash' ); ?>" />
					</div>
					<button type="button" class="button appointdash-filter-btn" id="appointdash-toggle-filters">
						<span class="dashicons dashicons-filter"></span>
						<?php esc_html_e( 'Filter', 'appointdash' ); ?>
					</button>
				</div>
				<div class="appointdash-table-controls-right">
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=appointdash-services' ) ); ?>" class="button appointdash-btn-outline appointdash-btn-icon" title="<?php esc_attr_e( 'Reload', 'appointdash' ); ?>">
						<span class="dashicons dashicons-update"></span>
					</a>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=appointdash-services&action=add' ) ); ?>" class="button button-primary appointdash-btn-primary appointdash-btn-success">
						<span class="dashicons dashicons-plus" style="font-size:16px; width:16px; height:16px; line-height:16px;"></span>
						<?php esc_html_e( 'New service...', 'appointdash' ); ?>
					</a>
				</div>
			</div>

			<!-- Advanced Filters Drawer -->
			<div class="appointdash-filter-drawer" id="appointdash-filters-drawer" style="<?php echo $filters_open ? 'display: block;' : ''; ?>">
				<div class="appointdash-filter-drawer-inner">
					<?php
					?>
					<div class="appointdash-filter-field">
						<label for="status"><?php esc_html_e( 'Status', 'appointdash' ); ?></label>
						<select name="status" id="status" class="appointdash-select">
							<option value=""><?php esc_html_e( 'All statuses', 'appointdash' ); ?></option>
							<option value="active" <?php selected( $current_status, 'active' ); ?>><?php esc_html_e( 'Active', 'appointdash' ); ?></option>
							<option value="inactive" <?php selected( $current_status, 'inactive' ); ?>><?php esc_html_e( 'Inactive', 'appointdash' ); ?></option>
						</select>
					</div>
					<div style="display: flex; align-items: center; gap: 12px; margin-top: 10px;">
						<button type="submit" class="button appointdash-btn-primary"><?php esc_html_e( 'Apply', 'appointdash' ); ?></button>
						<?php if ( $filters_open ) : ?>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=appointdash-services' ) ); ?>" class="appointdash-filter-clear"><?php esc_html_e( 'Clear filters', 'appointdash' ); ?></a>
						<?php endif; ?>
					</div>
				</div>
			</div>
		</form>

		<?php if ( empty( $services ) ) : ?>
			<div class="appointdash-empty-state" style="border: none; margin: 0; border-top: 1px solid var(--appointdash-border);">
				<div class="appointdash-empty-state__icon dashicons dashicons-clipboard"></div>
				<h2><?php esc_html_e( 'No services found', 'appointdash' ); ?></h2>
				<p><?php esc_html_e( 'Try clearing your filters or create a new service.', 'appointdash' ); ?></p>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=appointdash-services&action=add' ) ); ?>" class="button button-primary appointdash-btn-primary"><?php esc_html_e( 'Add Service', 'appointdash' ); ?></a>
			</div>
		<?php else : ?>
			<table class="appointdash-table">
				<thead>
					<tr>
						<th style="width: 40px;"></th>
						<th class="appointdash-col-id"><?php esc_html_e( 'ID', 'appointdash' ); ?></th>
						<th>
							<a href="<?php echo esc_url( appointdash_service_sort_url( 'name', $current_sort, $current_order ) ); ?>" class="<?php echo esc_attr( appointdash_service_sort_class( 'name', $current_sort, $current_order ) ); ?>">
								<?php esc_html_e( 'Title', 'appointdash' ); ?>
								<?php echo wp_kses_post( appointdash_service_sort_icon( 'name', $current_sort, $current_order ) ); ?>
							</a>
						</th>
						<?php
						?>
						<th>
							<a href="<?php echo esc_url( appointdash_service_sort_url( 'duration', $current_sort, $current_order ) ); ?>" class="<?php echo esc_attr( appointdash_service_sort_class( 'duration', $current_sort, $current_order ) ); ?>">
								<?php esc_html_e( 'Duration', 'appointdash' ); ?>
								<?php echo wp_kses_post( appointdash_service_sort_icon( 'duration', $current_sort, $current_order ) ); ?>
							</a>
						</th>
						<th>
							<a href="<?php echo esc_url( appointdash_service_sort_url( 'price', $current_sort, $current_order ) ); ?>" class="<?php echo esc_attr( appointdash_service_sort_class( 'price', $current_sort, $current_order ) ); ?>">
								<?php esc_html_e( 'Price', 'appointdash' ); ?>
								<?php echo wp_kses_post( appointdash_service_sort_icon( 'price', $current_sort, $current_order ) ); ?>
							</a>
						</th>
						<th>
							<a href="<?php echo esc_url( appointdash_service_sort_url( 'sort_order', $current_sort, $current_order ) ); ?>" class="<?php echo esc_attr( appointdash_service_sort_class( 'sort_order', $current_sort, $current_order ) ); ?>">
								<?php esc_html_e( 'Sort Order', 'appointdash' ); ?>
								<?php echo wp_kses_post( appointdash_service_sort_icon( 'sort_order', $current_sort, $current_order ) ); ?>
							</a>
						</th>
						<th class="appointdash-table__actions"><?php esc_html_e( 'Actions', 'appointdash' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php 
					$color_classes = array( 'green', 'red', 'purple', 'blue', 'yellow' );
					$idx = 0;
					foreach ( $services as $service ) :
						$color_class = $service->status === 'inactive' ? 'grey' : $color_classes[ $idx % count( $color_classes ) ];
						$idx++;
						$photo_url = ! empty( $service->photo_id ) ? wp_get_attachment_image_url( (int) $service->photo_id, 'thumbnail' ) : '';
						?>
						<tr>
							<td style="text-align: center;">
								<span class="appointdash-status-dot appointdash-status-dot--<?php echo esc_attr( $color_class ); ?>"></span>
							</td>
							<td class="appointdash-col-id">
								<code class="appointdash-id-chip" title="<?php esc_attr_e( 'Copy this ID for CSV import (service_id)', 'appointdash' ); ?>"><?php echo esc_html( (string) (int) $service->id ); ?></code>
							</td>
							<td>
								<div class="appointdash-staff-cell">
									<?php if ( $photo_url ) : ?>
										<img src="<?php echo esc_url( $photo_url ); ?>" alt="" class="appointdash-avatar" />
									<?php else : ?>
										<span class="appointdash-avatar appointdash-avatar--placeholder dashicons dashicons-format-image"></span>
									<?php endif; ?>
									<div>
										<strong><?php echo esc_html( $service->name ); ?></strong>
										<span class="appointdash-meta"><code><?php echo esc_html( $service->slug ); ?></code></span>
									</div>
								</div>
							</td>
							<?php
							?>
							<td><?php echo esc_html( (string) $service->duration_minutes ); ?> <?php esc_html_e( 'min', 'appointdash' ); ?></td>
							<td>
								<?php
								if ( null !== $service->price_amount && '' !== $service->price_amount ) {
									echo esc_html( $service->price_currency . ' ' . $service->price_amount );
								} else {
									echo '<span class="appointdash-muted">—</span>';
								}
								?>
							</td>
							<td><?php echo (int) $service->sort_order; ?></td>
							<td class="appointdash-table__actions">
								<a class="appointdash-action-btn" href="<?php echo esc_url( admin_url( 'admin.php?page=appointdash-services&action=edit&id=' . (int) $service->id ) ); ?>" title="<?php esc_attr_e( 'Edit', 'appointdash' ); ?>">
									<span class="dashicons dashicons-edit"></span>
								</a>
								<a class="appointdash-action-btn appointdash-action-btn--danger" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=appointdash-services&action=delete&id=' . (int) $service->id ), 'appointdash_delete_service_' . (int) $service->id ) ); ?>" data-confirm="<?php echo esc_attr( __( 'Delete this service? This action cannot be undone.', 'appointdash' ) ); ?>" title="<?php esc_attr_e( 'Delete', 'appointdash' ); ?>">
									<span class="dashicons dashicons-trash"></span>
								</a>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
	</div>

	<!-- Custom delete confirm modal -->
	<div class="appointdash-modal-overlay" id="appointdash-delete-confirm-modal">
		<div class="appointdash-modal-card">
			<p class="appointdash-modal-message" id="appointdash-delete-confirm-message"></p>
			<div class="appointdash-modal-buttons">
				<a href="#" class="button button-primary appointdash-btn-primary appointdash-btn-danger" id="appointdash-delete-confirm-yes"><?php esc_html_e( 'Yes', 'appointdash' ); ?></a>
				<button type="button" class="button appointdash-btn-outline" id="appointdash-delete-confirm-cancel"><?php esc_html_e( 'Cancel', 'appointdash' ); ?></button>
			</div>
		</div>
	</div>
</div>
