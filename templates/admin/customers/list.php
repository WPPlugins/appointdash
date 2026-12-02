<?php
/**
 * Customers list template.
 *
 * @var object[]            $customers
 * @var array<int,int>      $booking_counts
 * @var array<int,object[]> $tags_map
 * @var object[]            $all_tags
 * @var array               $filters
 * @var bool                $can_manage_customers
 * @var bool                $can_add_customers
 * @var string              $notice
 * @var string[]            $errors
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- View variables are extracted into this template's scope by View::render(); they are not globals. Functions and hooks here are prefixed.

use AmtekBooking\Admin\View;
use AmtekBooking\Domain\Customer\CustomerService;

$current_search = $filters['search'] ?? '';
$current_status = $filters['status'] ?? '';
$current_tag    = (int) ( $filters['tag_id'] ?? 0 );
$current_sort   = $filters['sort_by'] ?? 'created_at_utc';
$current_order  = $filters['order'] ?? 'desc';
$has_filters    = $current_search || $current_status || $current_tag;
$tags_map       = $tags_map ?? array();
$all_tags       = $all_tags ?? array();
$can_manage_customers = ! empty( $can_manage_customers );
$can_add_customers    = ! empty( $can_add_customers );

/**
 * @param string $field Column key.
 */
function appointdash_customer_sort_url( string $field, string $current_sort, string $current_order ): string {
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

/**
 * @param string $field Column key.
 */
function appointdash_customer_sort_class( string $field, string $current_sort, string $current_order ): string {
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
			'title'    => __( 'Customers', 'appointdash' ),
			'subtitle' => __( 'Accounts linked to bookings. Assign tags to filter and prioritize customers.', 'appointdash' ),
		)
	);
	View::partial( 'notices', array( 'notice' => $notice, 'errors' => $errors ?? array() ) );
	?>

	<div class="appointdash-table-card">
		<form method="get" id="appointdash-customers-list-form">
			<input type="hidden" name="page" value="appointdash-customers" />

			<div class="appointdash-table-controls">
				<div class="appointdash-table-controls-left">
					<div class="appointdash-search-wrap">
						<span class="appointdash-search-icon dashicons dashicons-search"></span>
						<input type="text" name="search" class="appointdash-input" value="<?php echo esc_attr( $current_search ); ?>" placeholder="<?php esc_attr_e( 'Search by name, email, phone…', 'appointdash' ); ?>" />
					</div>
					<?php if ( $can_manage_customers ) : ?>
						<button type="button" class="button appointdash-filter-btn" id="appointdash-toggle-filters">
							<span class="dashicons dashicons-filter"></span>
							<?php esc_html_e( 'Filter', 'appointdash' ); ?>
						</button>
					<?php endif; ?>
				</div>
				<div class="appointdash-table-controls-right">
					<?php if ( $can_manage_customers ) : ?>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=appointdash-customer-tags' ) ); ?>" class="button appointdash-btn-outline">
							<span class="dashicons dashicons-tag" style="font-size:16px; width:16px; height:16px; line-height:16px;"></span>
							<?php esc_html_e( 'Manage tags', 'appointdash' ); ?>
						</a>
					<?php endif; ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=appointdash-customers' ) ); ?>" class="button appointdash-btn-outline appointdash-btn-icon" title="<?php esc_attr_e( 'Reload', 'appointdash' ); ?>">
						<span class="dashicons dashicons-update"></span>
					</a>
					<?php if ( $can_add_customers ) : ?>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=appointdash-customers&action=add' ) ); ?>" class="button button-primary appointdash-btn-primary appointdash-btn-success">
							<span class="dashicons dashicons-plus" style="font-size:16px; width:16px; height:16px; line-height:16px;"></span>
							<?php esc_html_e( 'New customer…', 'appointdash' ); ?>
						</a>
					<?php endif; ?>
				</div>
			</div>

			<div class="appointdash-filter-drawer" id="appointdash-filters-drawer" style="<?php echo ( $current_status || $current_tag ) ? 'display: block;' : ''; ?>">
				<div class="appointdash-filter-drawer-inner">
					<div class="appointdash-filter-field">
						<label for="status"><?php esc_html_e( 'Status', 'appointdash' ); ?></label>
						<select name="status" id="status" class="appointdash-select">
							<option value=""><?php esc_html_e( 'All statuses', 'appointdash' ); ?></option>
							<option value="active" <?php selected( $current_status, 'active' ); ?>><?php esc_html_e( 'Active', 'appointdash' ); ?></option>
							<option value="blocked" <?php selected( $current_status, 'blocked' ); ?>><?php esc_html_e( 'Blocked', 'appointdash' ); ?></option>
						</select>
					</div>
					<div class="appointdash-filter-field">
						<label for="tag_id"><?php esc_html_e( 'Tag', 'appointdash' ); ?></label>
						<select name="tag_id" id="tag_id" class="appointdash-select">
							<option value=""><?php esc_html_e( 'All tags', 'appointdash' ); ?></option>
							<?php foreach ( $all_tags as $tag ) : ?>
								<option value="<?php echo esc_attr( (string) $tag->id ); ?>" <?php selected( $current_tag, (int) $tag->id ); ?>>
									<?php echo esc_html( (string) $tag->name ); ?>
								</option>
							<?php endforeach; ?>
						</select>
					</div>
					<div style="display: flex; align-items: center; gap: 12px; margin-top: 10px;">
						<button type="submit" class="button appointdash-btn-primary"><?php esc_html_e( 'Apply', 'appointdash' ); ?></button>
						<?php if ( $has_filters ) : ?>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=appointdash-customers' ) ); ?>" class="appointdash-filter-clear"><?php esc_html_e( 'Clear filters', 'appointdash' ); ?></a>
						<?php endif; ?>
					</div>
				</div>
			</div>
		</form>

		<?php if ( empty( $customers ) ) : ?>
			<div class="appointdash-empty-state" style="border: none; margin: 0; border-top: 1px solid var(--appointdash-border);">
				<div class="appointdash-empty-state__icon dashicons dashicons-groups"></div>
				<h2><?php esc_html_e( 'No customers found', 'appointdash' ); ?></h2>
				<p><?php esc_html_e( 'Customers appear here after they register through the booking widget, or when you create an account manually.', 'appointdash' ); ?></p>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=appointdash-customers&action=add' ) ); ?>" class="button button-primary appointdash-btn-primary"><?php esc_html_e( 'Add Customer', 'appointdash' ); ?></a>
			</div>
		<?php else : ?>
			<table class="appointdash-table">
				<thead>
					<tr>
						<th style="width: 40px;"></th>
						<th class="appointdash-col-id"><?php esc_html_e( 'ID', 'appointdash' ); ?></th>
						<th>
							<a href="<?php echo esc_url( appointdash_customer_sort_url( 'name', $current_sort, $current_order ) ); ?>" class="<?php echo esc_attr( appointdash_customer_sort_class( 'name', $current_sort, $current_order ) ); ?>">
								<?php esc_html_e( 'Name', 'appointdash' ); ?>
							</a>
						</th>
						<th>
							<a href="<?php echo esc_url( appointdash_customer_sort_url( 'email', $current_sort, $current_order ) ); ?>" class="<?php echo esc_attr( appointdash_customer_sort_class( 'email', $current_sort, $current_order ) ); ?>">
								<?php esc_html_e( 'Email', 'appointdash' ); ?>
							</a>
						</th>
						<th><?php esc_html_e( 'Phone', 'appointdash' ); ?></th>
						<th><?php esc_html_e( 'Tags', 'appointdash' ); ?></th>
						<th><?php esc_html_e( 'Bookings', 'appointdash' ); ?></th>
						<th>
							<a href="<?php echo esc_url( appointdash_customer_sort_url( 'created_at_utc', $current_sort, $current_order ) ); ?>" class="<?php echo esc_attr( appointdash_customer_sort_class( 'created_at_utc', $current_sort, $current_order ) ); ?>">
								<?php esc_html_e( 'Created', 'appointdash' ); ?>
							</a>
						</th>
						<th class="appointdash-table__actions"><?php esc_html_e( 'Actions', 'appointdash' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $customers as $customer ) : ?>
						<?php
						$booking_count = (int) ( $booking_counts[ (int) $customer->id ] ?? 0 );
						if ( $booking_count > 0 ) {
							$confirm = sprintf(
								/* translators: %d: number of bookings */
								__( 'Delete this customer and all of their bookings (%d)? This cannot be undone.', 'appointdash' ),
								$booking_count
							);
						} else {
							$confirm = __( 'Delete this customer? This cannot be undone.', 'appointdash' );
						}
						?>
						<tr>
							<td style="text-align: center;">
								<span class="appointdash-status-dot appointdash-status-dot--<?php echo 'active' === $customer->status ? 'green' : 'grey'; ?>"></span>
							</td>
							<td class="appointdash-col-id">
								<code class="appointdash-id-chip" title="<?php esc_attr_e( 'Customer ID', 'appointdash' ); ?>"><?php echo esc_html( (string) (int) $customer->id ); ?></code>
							</td>
							<td>
								<strong><?php echo esc_html( CustomerService::format_display_name( $customer ) ); ?></strong>
								<?php if ( 'blocked' === $customer->status ) : ?>
									<span class="appointdash-meta"><?php esc_html_e( 'Blocked', 'appointdash' ); ?></span>
								<?php endif; ?>
							</td>
							<td><?php echo esc_html( (string) $customer->email ); ?></td>
							<td><?php echo $customer->phone ? esc_html( (string) $customer->phone ) : '<span class="appointdash-muted">—</span>'; ?></td>
							<td>
								<?php
								$customer_tags = $tags_map[ (int) $customer->id ] ?? array();
								if ( empty( $customer_tags ) ) :
									?>
									<span class="appointdash-muted">—</span>
								<?php else : ?>
									<span class="appointdash-tag-list">
										<?php foreach ( $customer_tags as $tag ) : ?>
											<span class="appointdash-tag-chip" <?php echo ! empty( $tag->color ) ? 'style="--appointdash-tag-color:' . esc_attr( (string) $tag->color ) . '"' : ''; ?>>
												<?php echo esc_html( (string) $tag->name ); ?>
											</span>
										<?php endforeach; ?>
									</span>
								<?php endif; ?>
							</td>
							<td><?php echo esc_html( (string) $booking_count ); ?></td>
							<td><?php echo esc_html( substr( (string) $customer->created_at_utc, 0, 10 ) ); ?></td>
							<td class="appointdash-table__actions">
								<?php if ( $can_manage_customers ) : ?>
									<a class="appointdash-action-btn" href="<?php echo esc_url( admin_url( 'admin.php?page=appointdash-customers&action=edit&id=' . (int) $customer->id ) ); ?>" title="<?php esc_attr_e( 'Edit', 'appointdash' ); ?>">
										<span class="dashicons dashicons-edit"></span>
									</a>
									<a class="appointdash-action-btn appointdash-action-btn--danger" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=appointdash-customers&action=delete&id=' . (int) $customer->id ), 'appointdash_delete_customer_' . (int) $customer->id ) ); ?>" data-confirm="<?php echo esc_attr( $confirm ); ?>" title="<?php esc_attr_e( 'Delete', 'appointdash' ); ?>">
										<span class="dashicons dashicons-trash"></span>
									</a>
								<?php else : ?>
									<span class="appointdash-muted">—</span>
								<?php endif; ?>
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
