<?php
/**
 * Customer tags admin CRUD.
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Admin\Pages;

use AmtekBooking\Admin\View;
use AmtekBooking\Database\Repositories\CustomerTagRepository;
use AmtekBooking\Support\Sanitizer;
use AmtekBooking\Support\Validator;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class CustomerTagsPage {

	private CustomerTagRepository $tags;

	public function __construct() {
		$this->tags = new CustomerTagRepository();
	}

	public function register_handlers(): void {
		add_action( 'admin_init', array( $this, 'handle_requests' ) );
	}

	public function handle_requests(): void {
		if ( ! isset( $_GET['page'] ) || 'appointdash-customer-tags' !== $_GET['page'] ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}

		if ( isset( $_GET['action'], $_GET['id'], $_GET['_wpnonce'] ) && 'delete' === $_GET['action'] ) { // phpcs:ignore WordPress.Security.NonceVerification
			$this->handle_delete();
			return;
		}

		if ( isset( $_POST['appointdash_tag_nonce'], $_POST['appointdash_tag_save'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$this->handle_save();
		}
	}

	public function render(): void {
		if ( ! current_user_can( 'appointdash_manage_customers' ) ) {
			wp_die( esc_html__( 'You do not have permission to manage customer tags.', 'appointdash' ) );
		}

		$action = isset( $_GET['action'] ) ? sanitize_text_field( wp_unslash( $_GET['action'] ) ) : 'list'; // phpcs:ignore WordPress.Security.NonceVerification

		if ( in_array( $action, array( 'add', 'edit' ), true ) ) {
			$this->render_form( $action );
			return;
		}

		$this->render_list();
	}

	private function render_list(): void {
		$filters = array(
			'search' => isset( $_GET['search'] ) ? sanitize_text_field( wp_unslash( $_GET['search'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification
		);

		$items = $this->tags->search_and_filter( $filters );
		$ids   = array_map(
			static function ( $row ): int {
				return (int) $row->id;
			},
			$items
		);

		View::render(
			'customer-tags/list',
			array(
				'tags'            => $items,
				'customer_counts' => $this->tags->get_customer_counts_map( $ids ),
				'filters'         => $filters,
				'notice'          => $this->get_notice(),
				'errors'          => $this->get_errors(),
			)
		);
	}

	private function render_form( string $action ): void {
		$id   = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		$item = 'edit' === $action ? $this->tags->find( $id ) : null;

		if ( 'edit' === $action && ! $item ) {
			wp_die( esc_html__( 'Tag not found.', 'appointdash' ) );
		}

		View::render(
			'customer-tags/form',
			array(
				'action' => $action,
				'item'   => $item,
				'notice' => $this->get_notice(),
				'errors' => $this->get_errors(),
			)
		);
	}

	private function handle_save(): void {
		if ( ! current_user_can( 'appointdash_manage_customers' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'appointdash' ) );
		}

		check_admin_referer( 'appointdash_tag_save', 'appointdash_tag_nonce' );

		$id    = absint( $_POST['tag_id'] ?? 0 );
		$name  = sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) );
		$color = sanitize_text_field( wp_unslash( $_POST['color'] ?? '' ) );

		$errors = Validator::required_string( $name, __( 'Tag name', 'appointdash' ) );

		if ( $this->tags->name_exists( $name, $id ) ) {
			$errors[] = __( 'That tag name is already in use.', 'appointdash' );
		}

		if ( '' !== $color && ! preg_match( '/^#([A-Fa-f0-9]{3}|[A-Fa-f0-9]{6})$/', $color ) ) {
			$errors[] = __( 'Color must be a valid hex value (e.g. #3b82f6).', 'appointdash' );
		}

		if ( ! empty( $errors ) ) {
			$this->store_errors( $errors );
			$redirect = $id
				? admin_url( 'admin.php?page=appointdash-customer-tags&action=edit&id=' . $id )
				: admin_url( 'admin.php?page=appointdash-customer-tags&action=add' );
			wp_safe_redirect( $redirect );
			exit;
		}

		$data = array(
			'name'  => $name,
			'color' => $color ?: null,
		);

		if ( $id > 0 ) {
			$this->tags->update_tag( $id, $data );
			$tag_id  = $id;
			$message = 'updated';
		} else {
			$tag_id  = $this->tags->create( $data );
			$message = 'created';
		}

		$this->store_notice( $message );
		wp_safe_redirect( admin_url( 'admin.php?page=appointdash-customer-tags&action=edit&id=' . $tag_id ) );
		exit;
	}

	private function handle_delete(): void {
		if ( ! current_user_can( 'appointdash_manage_customers' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'appointdash' ) );
		}

		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		check_admin_referer( 'appointdash_delete_tag_' . $id );

		$this->tags->delete_tag( $id );
		$this->store_notice( 'deleted' );
		wp_safe_redirect( admin_url( 'admin.php?page=appointdash-customer-tags' ) );
		exit;
	}

	private function store_notice( string $code ): void {
		set_transient( 'appointdash_tag_notice_' . get_current_user_id(), $code, 30 );
	}

	/**
	 * @param string[] $errors Error messages.
	 */
	private function store_errors( array $errors ): void {
		set_transient( 'appointdash_tag_errors_' . get_current_user_id(), $errors, 30 );
	}

	private function get_notice(): string {
		$code = get_transient( 'appointdash_tag_notice_' . get_current_user_id() );
		delete_transient( 'appointdash_tag_notice_' . get_current_user_id() );

		$messages = array(
			'created' => __( 'Tag created.', 'appointdash' ),
			'updated' => __( 'Tag updated.', 'appointdash' ),
			'deleted' => __( 'Tag deleted.', 'appointdash' ),
		);

		return $messages[ $code ] ?? '';
	}

	/**
	 * @return string[]
	 */
	private function get_errors(): array {
		$errors = get_transient( 'appointdash_tag_errors_' . get_current_user_id() );
		delete_transient( 'appointdash_tag_errors_' . get_current_user_id() );
		return is_array( $errors ) ? $errors : array();
	}
}
