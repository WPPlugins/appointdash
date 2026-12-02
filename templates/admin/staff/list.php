<?php
/**
 * Staff list template.
 *
 * @var object[] $staff_members
 * @var array<int,string[]> $staff_services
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

$current_search  = $filters['search'] ?? '';
$current_status  = $filters['status'] ?? '';
$current_service = $filters['service_id'] ?? 0;
$current_sort    = $filters['sort_by'] ?? 'sort_order';
$current_order   = $filters['order'] ?? 'asc';
$errors          = $errors ?? array();

function appointdash_sort_url( string $field, string $current_sort, string $current_order ): string {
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

function appointdash_sort_class( string $field, string $current_sort, string $current_order ): string {
	if ( $current_sort !== $field ) {
		return 'appointdash-sort-link';
	}
	return 'appointdash-sort-link is-sorted is-' . $current_order;
}

function appointdash_sort_icon( string $field, string $current_sort, string $current_order ): string {
	return '<span class="appointdash-sort-arrow">&#8645;</span>';
}
?>
<div class="wrap appointdash-admin-wrap">
	<?php
	View::partial(
		'page-header',
		array(
			'title'    => \AmtekBooking\Support\Labels::staff_plural(),
			'subtitle' => __( 'Manage service providers and their availability.', 'appointdash' ),
		)
	);
	View::partial( 'notices', array( 'notice' => $notice, 'errors' => $errors ) );
	?>

	<div class="appointdash-table-card">
		<form method="get" id="appointdash-staff-list-form">
			<input type="hidden" name="page" value="appointdash-staff" />

			<!-- Integrated Controls Row -->
			<div class="appointdash-table-controls">
				<div class="appointdash-table-controls-left">
					<div class="appointdash-search-wrap">
						<span class="appointdash-search-icon dashicons dashicons-search"></span>
						<input type="text" name="search" class="appointdash-input" value="<?php echo esc_attr( $current_search ); ?>" placeholder="<?php esc_attr_e( 'Quick search by name, email, phone...', 'appointdash' ); ?>" />
					</div>
					<button type="button" class="button appointdash-filter-btn" id="appointdash-toggle-filters">
						<span class="dashicons dashicons-filter"></span>
						<?php esc_html_e( 'Filter', 'appointdash' ); ?>
					</button>
				</div>
				<div class="appointdash-table-controls-right">
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=appointdash-staff' ) ); ?>" class="button appointdash-btn-outline appointdash-btn-icon" title="<?php esc_attr_e( 'Reload', 'appointdash' ); ?>">
						<span class="dashicons dashicons-update"></span>
					</a>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=appointdash-staff&action=add' ) ); ?>" class="button button-primary appointdash-btn-primary appointdash-btn-success">
						<span class="dashicons dashicons-plus" style="font-size:16px; width:16px; height:16px; line-height:16px;"></span>
						<?php
						printf(
							/* translators: %s: configured staff singular label (lowercase) */
							esc_html__( 'New %s…', 'appointdash' ),
							esc_html( \AmtekBooking\Support\Labels::staff_singular_lower() )
						);
						?>
					</a>
				</div>
			</div>

			<!-- Advanced Filters Drawer -->
			<div class="appointdash-filter-drawer" id="appointdash-filters-drawer" style="<?php echo ( $current_status || $current_service ) ? 'display: block;' : ''; ?>">
				<div class="appointdash-filter-drawer-inner">
					<div class="appointdash-filter-field">
						<label for="status"><?php esc_html_e( 'Status', 'appointdash' ); ?></label>
						<select name="status" id="status" class="appointdash-select">
							<option value=""><?php esc_html_e( 'All statuses', 'appointdash' ); ?></option>
							<option value="active" <?php selected( $current_status, 'active' ); ?>><?php esc_html_e( 'Active', 'appointdash' ); ?></option>
							<option value="inactive" <?php selected( $current_status, 'inactive' ); ?>><?php esc_html_e( 'Inactive', 'appointdash' ); ?></option>
						</select>
					</div>
					<div class="appointdash-filter-field">
						<label for="service_id"><?php esc_html_e( 'Assigned Service', 'appointdash' ); ?></label>
						<select name="service_id" id="service_id" class="appointdash-select">
							<option value="0"><?php esc_html_e( 'All services', 'appointdash' ); ?></option>
							<?php foreach ( $services as $service ) : ?>
								<option value="<?php echo esc_attr( (string) $service->id ); ?>" <?php selected( $current_service, (int) $service->id ); ?>>
									<?php echo esc_html( $service->name ); ?>
								</option>
							<?php endforeach; ?>
						</select>
					</div>
					<div style="display: flex; align-items: center; gap: 12px; margin-top: 10px;">
						<button type="submit" class="button appointdash-btn-primary"><?php esc_html_e( 'Apply', 'appointdash' ); ?></button>
						<?php if ( $current_search || $current_status || $current_service ) : ?>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=appointdash-staff' ) ); ?>" class="appointdash-filter-clear"><?php esc_html_e( 'Clear filters', 'appointdash' ); ?></a>
						<?php endif; ?>
					</div>
				</div>
			</div>
		</form>

		<?php if ( empty( $staff_members ) ) : ?>
			<div class="appointdash-empty-state" style="border: none; margin: 0; border-top: 1px solid var(--appointdash-border);">
				<div class="appointdash-empty-state__icon dashicons dashicons-groups"></div>
				<h2>
					<?php
					printf(
						/* translators: %s: configured staff plural label (lowercase) */
						esc_html__( 'No %s found', 'appointdash' ),
						esc_html( \AmtekBooking\Support\Labels::staff_plural_lower() )
					);
					?>
				</h2>
				<p><?php esc_html_e( 'Try clearing your filters or create a new team member.', 'appointdash' ); ?></p>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=appointdash-staff&action=add' ) ); ?>" class="button button-primary appointdash-btn-primary">
					<?php
					printf(
						/* translators: %s: configured staff singular label */
						esc_html__( 'Add %s', 'appointdash' ),
						esc_html( \AmtekBooking\Support\Labels::staff_singular() )
					);
					?>
				</a>
			</div>
		<?php else : ?>
			<table class="appointdash-table">
				<thead>
					<tr>
						<th style="width: 40px;"></th>
						<th class="appointdash-col-id"><?php esc_html_e( 'ID', 'appointdash' ); ?></th>
						<th>
							<a href="<?php echo esc_url( appointdash_sort_url( 'name', $current_sort, $current_order ) ); ?>" class="<?php echo esc_attr( appointdash_sort_class( 'name', $current_sort, $current_order ) ); ?>">
								<?php esc_html_e( 'Name', 'appointdash' ); ?>
								<?php echo wp_kses_post( appointdash_sort_icon( 'name', $current_sort, $current_order ) ); ?>
							</a>
						</th>
						<th>
							<a href="<?php echo esc_url( appointdash_sort_url( 'email', $current_sort, $current_order ) ); ?>" class="<?php echo esc_attr( appointdash_sort_class( 'email', $current_sort, $current_order ) ); ?>">
								<?php esc_html_e( 'Email', 'appointdash' ); ?>
								<?php echo wp_kses_post( appointdash_sort_icon( 'email', $current_sort, $current_order ) ); ?>
							</a>
						</th>
						<th>
							<?php esc_html_e( 'Phone', 'appointdash' ); ?>
						</th>
						<th>
							<?php esc_html_e( 'Services', 'appointdash' ); ?>
						</th>
						<th>
							<a href="<?php echo esc_url( appointdash_sort_url( 'sort_order', $current_sort, $current_order ) ); ?>" class="<?php echo esc_attr( appointdash_sort_class( 'sort_order', $current_sort, $current_order ) ); ?>">
								<?php esc_html_e( 'Sort Order', 'appointdash' ); ?>
								<?php echo wp_kses_post( appointdash_sort_icon( 'sort_order', $current_sort, $current_order ) ); ?>
							</a>
						</th>
						<th class="appointdash-table__actions"><?php esc_html_e( 'Actions', 'appointdash' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $staff_members as $member ) : ?>
						<?php
						$photo_url = ! empty( $member->photo_id ) ? wp_get_attachment_image_url( (int) $member->photo_id, 'thumbnail' ) : '';
						$status_dot_class = $member->status === 'inactive' ? 'grey' : 'blue';
						?>
						<tr>
							<td style="text-align: center;">
								<span class="appointdash-status-dot appointdash-status-dot--<?php echo esc_attr( $status_dot_class ); ?>"></span>
							</td>
							<td class="appointdash-col-id">
								<code class="appointdash-id-chip" title="<?php esc_attr_e( 'Copy this ID for CSV import (staff_id)', 'appointdash' ); ?>"><?php echo esc_html( (string) (int) $member->id ); ?></code>
							</td>
							<td>
								<div class="appointdash-staff-cell">
									<?php if ( $photo_url ) : ?>
										<img src="<?php echo esc_url( $photo_url ); ?>" alt="" class="appointdash-avatar" />
									<?php else : ?>
										<span class="appointdash-avatar appointdash-avatar--placeholder dashicons dashicons-admin-users"></span>
									<?php endif; ?>
									<div>
										<strong><?php echo esc_html( $member->display_name ); ?></strong>
										<?php if ( $member->bio ) : ?>
											<span class="appointdash-meta"><?php echo esc_html( wp_trim_words( $member->bio, 8 ) ); ?></span>
										<?php endif; ?>
									</div>
								</div>
							</td>
							<td>
								<?php if ( $member->email ) : ?>
									<a href="mailto:<?php echo esc_attr( (string) $member->email ); ?>"><?php echo esc_html( (string) $member->email ); ?></a>
								<?php else : ?>
									<span class="appointdash-muted">—</span>
								<?php endif; ?>
							</td>
							<td>
								<?php if ( $member->phone ) : ?>
									<span><?php echo esc_html( (string) $member->phone ); ?></span>
								<?php else : ?>
									<span class="appointdash-muted">—</span>
								<?php endif; ?>
							</td>
							<td>
								<?php
								$assigned_services = $staff_services[ (int) $member->id ] ?? array();
								if ( ! empty( $assigned_services ) ) :
									?>
									<span><?php echo esc_html( implode( ', ', $assigned_services ) ); ?></span>
								<?php else : ?>
									<span class="appointdash-muted">—</span>
								<?php endif; ?>
							</td>
							<td><?php echo (int) $member->sort_order; ?></td>
							<td class="appointdash-table__actions">
								<a class="appointdash-action-btn" href="<?php echo esc_url( admin_url( 'admin.php?page=appointdash-staff&action=edit&id=' . (int) $member->id ) ); ?>" title="<?php esc_attr_e( 'Edit', 'appointdash' ); ?>">
									<span class="dashicons dashicons-edit"></span>
								</a>
								<a class="appointdash-action-btn appointdash-action-btn--danger" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=appointdash-staff&action=delete&id=' . (int) $member->id ), 'appointdash_delete_staff_' . (int) $member->id ) ); ?>" data-confirm="<?php echo esc_attr( sprintf(
									/* translators: %s: configured staff singular label (lowercase) */
									__( 'Delete this %s? This action cannot be undone.', 'appointdash' ),
									\AmtekBooking\Support\Labels::staff_singular_lower()
								) ); ?>" title="<?php esc_attr_e( 'Delete', 'appointdash' ); ?>">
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
