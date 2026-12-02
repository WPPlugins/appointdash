<?php
/**
 * Status badge partial.
 *
 * @var string $status
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- View variables are extracted into this template's scope by View::render(); they are not globals. Functions and hooks here are prefixed.

$class = match ( $status ) {
	'active'    => 'appointdash-badge--active',
	'confirmed' => 'appointdash-badge--confirmed',
	'pending'   => 'appointdash-badge--pending',
	'completed' => 'appointdash-badge--completed',
	'cancelled' => 'appointdash-badge--cancelled',
	'archived'  => 'appointdash-badge--archived',
	'rejected', 'inactive' => 'appointdash-badge--rejected',
	default     => 'appointdash-badge--inactive',
};
?>
<span class="appointdash-badge <?php echo esc_attr( $class ); ?>"><?php echo esc_html( ucfirst( $status ) ); ?></span>
