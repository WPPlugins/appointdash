<?php
/**
 * Admin placeholder page template.
 *
 * @var string $title
 * @var string $description
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- View variables are extracted into this template's scope by View::render(); they are not globals. Functions and hooks here are prefixed.

use AmtekBooking\Admin\View;
?>
<div class="wrap appointdash-admin-wrap">
	<?php
	View::partial(
		'page-header',
		array(
			'title'    => $title,
			'subtitle' => $description,
		)
	);
	?>
	<div class="appointdash-placeholder-card">
		<p class="appointdash-placeholder-text"><?php echo esc_html( $description ); ?></p>
	</div>
</div>
