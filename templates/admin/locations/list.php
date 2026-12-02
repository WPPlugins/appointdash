<?php
/**
 * Locations list template.
 *
 * @var object[] $locations
 * @var array    $filters
 * @var string   $notice
 * @var string[] $errors
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- View variables are extracted into this template's scope by View::render(); they are not globals. Functions and hooks here are prefixed.

use AmtekBooking\Admin\View;

$current_search  = $filters['search'] ?? '';
$current_status  = $filters['status'] ?? '';
$current_sort    = $filters['sort_by'] ?? 'sort_order';
$current_order   = $filters['order'] ?? 'asc';
$errors          = $errors ?? array();

function appointdash_location_sort_url( string $field, string $current_sort, string $current_order ): string {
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

function appointdash_location_sort_class( string $field, string $current_sort, string $current_order ): string {
	if ( $current_sort !== $field ) {
		return 'appointdash-sort-link';
	}
	return 'appointdash-sort-link is-sorted is-' . $current_order;
}
?>
<div class="wrap appointdash-admin-wrap">
	<?php
	View::partial(
		'page-header',
		array(
			'title'    => __( 'Locations', 'appointdash' ),
			'subtitle' => __( 'Business branches, hours of operation, and staff/service assignments.', 'appointdash' ),
		)
	);
	View::partial( 'notices', array( 'notice' => $notice, 'errors' => $errors ) );
	?>

	<div class="appointdash-table-card">
		<form method="get" id="appointdash-locations-list-form">
			<input type="hidden" name="page" value="appointdash-locations" />

			<div class="appointdash-table-controls">
				<div class="appointdash-table-controls-left">
					<div class="appointdash-search-wrap">
						<span class="appointdash-search-icon dashicons dashicons-search"></span>
						<input type="text" name="search" class="appointdash-input" value="<?php echo esc_attr( $current_search ); ?>" placeholder="<?php esc_attr_e( 'Search by name, city…', 'appointdash' ); ?>" />
					</div>
					<button type="button" class="button appointdash-filter-btn" id="appointdash-toggle-filters">
						<span class="dashicons dashicons-filter"></span>
						<?php esc_html_e( 'Filter', 'appointdash' ); ?>
					</button>
				</div>
				<div class="appointdash-table-controls-right">
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=appointdash-locations' ) ); ?>" class="button appointdash-btn-outline appointdash-btn-icon" title="<?php esc_attr_e( 'Reload', 'appointdash' ); ?>">
						<span class="dashicons dashicons-update"></span>
					</a>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=appointdash-locations&action=add' ) ); ?>" class="button button-primary appointdash-btn-primary appointdash-btn-success">
						<span class="dashicons dashicons-plus" style="font-size:16px; width:16px; height:16px; line-height:16px;"></span>
						<?php esc_html_e( 'New location…', 'appointdash' ); ?>
					</a>
				</div>
			</div>

			<div class="appointdash-filter-drawer" id="appointdash-filters-drawer" style="<?php echo $current_status ? 'display: block;' : ''; ?>">
				<div class="appointdash-filter-drawer-inner">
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
						<?php if ( $current_search || $current_status ) : ?>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=appointdash-locations' ) ); ?>" class="appointdash-filter-clear"><?php esc_html_e( 'Clear filters', 'appointdash' ); ?></a>
						<?php endif; ?>
					</div>
				</div>
			</div>
		</form>

		<?php if ( empty( $locations ) ) : ?>
			<div class="appointdash-empty-state" style="border: none; margin: 0; border-top: 1px solid var(--appointdash-border);">
				<div class="appointdash-empty-state__icon dashicons dashicons-location"></div>
				<h2><?php esc_html_e( 'No locations found', 'appointdash' ); ?></h2>
				<p><?php esc_html_e( 'Add your first business location and set its hours of operation.', 'appointdash' ); ?></p>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=appointdash-locations&action=add' ) ); ?>" class="button button-primary appointdash-btn-primary"><?php esc_html_e( 'Add Location', 'appointdash' ); ?></a>
			</div>
		<?php else : ?>
			<table class="appointdash-table">
				<thead>
					<tr>
						<th style="width: 40px;"></th>
						<th class="appointdash-col-id"><?php esc_html_e( 'ID', 'appointdash' ); ?></th>
						<th>
							<a href="<?php echo esc_url( appointdash_location_sort_url( 'name', $current_sort, $current_order ) ); ?>" class="<?php echo esc_attr( appointdash_location_sort_class( 'name', $current_sort, $current_order ) ); ?>">
								<?php esc_html_e( 'Name', 'appointdash' ); ?>
							</a>
						</th>
						<th><?php esc_html_e( 'Address', 'appointdash' ); ?></th>
						<th><?php esc_html_e( 'Timezone', 'appointdash' ); ?></th>
						<th>
							<a href="<?php echo esc_url( appointdash_location_sort_url( 'sort_order', $current_sort, $current_order ) ); ?>" class="<?php echo esc_attr( appointdash_location_sort_class( 'sort_order', $current_sort, $current_order ) ); ?>">
								<?php esc_html_e( 'Sort', 'appointdash' ); ?>
							</a>
						</th>
						<th class="appointdash-table__actions"><?php esc_html_e( 'Actions', 'appointdash' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $locations as $location ) : ?>
						<?php
						$address_parts = array_filter(
							array(
								$location->address_line_1 ?? '',
								$location->city ?? '',
								$location->state ?? '',
								$location->postal_code ?? '',
							)
						);
						$address = implode( ', ', $address_parts );
						?>
						<tr>
							<td style="text-align: center;">
								<span class="appointdash-status-dot appointdash-status-dot--<?php echo 'active' === $location->status ? 'green' : 'grey'; ?>"></span>
							</td>
							<td class="appointdash-col-id">
								<code class="appointdash-id-chip" title="<?php esc_attr_e( 'Copy this ID for CSV import (location_id)', 'appointdash' ); ?>"><?php echo esc_html( (string) (int) $location->id ); ?></code>
							</td>
							<td>
								<strong><?php echo esc_html( $location->name ); ?></strong>
								<span class="appointdash-meta"><code><?php echo esc_html( $location->slug ); ?></code></span>
							</td>
							<td><?php echo $address ? esc_html( $address ) : '<span class="appointdash-muted">—</span>'; ?></td>
							<td><?php echo esc_html( $location->timezone ? \AmtekBooking\Support\Timezone::label( (string) $location->timezone ) : '—' ); ?></td>
							<td><?php echo (int) $location->sort_order; ?></td>
							<td class="appointdash-table__actions">
								<a class="appointdash-action-btn" href="<?php echo esc_url( admin_url( 'admin.php?page=appointdash-locations&action=edit&id=' . (int) $location->id ) ); ?>" title="<?php esc_attr_e( 'Edit', 'appointdash' ); ?>">
									<span class="dashicons dashicons-edit"></span>
								</a>
								<a class="appointdash-action-btn appointdash-action-btn--danger" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=appointdash-locations&action=delete&id=' . (int) $location->id ), 'appointdash_delete_location_' . (int) $location->id ) ); ?>" data-confirm="<?php echo esc_attr( __( 'Delete this location? This action cannot be undone.', 'appointdash' ) ); ?>" title="<?php esc_attr_e( 'Delete', 'appointdash' ); ?>">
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
				<a href="#" class="button button-primary appointdash-btn-primary appointdash-btn-danger" id="appointdash-delete-confirm-yes"><?php esc_html_e( 'Yes', 'appointdash' ); ?></a>
				<button type="button" class="button appointdash-btn-outline" id="appointdash-delete-confirm-cancel"><?php esc_html_e( 'Cancel', 'appointdash' ); ?></button>
			</div>
		</div>
	</div>
</div>
