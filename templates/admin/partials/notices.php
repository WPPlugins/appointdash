<?php
/**
 * Admin notices partial.
 *
 * @var string   $notice
 * @var string[] $errors
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- View variables are extracted into this template's scope by View::render(); they are not globals. Functions and hooks here are prefixed.

$errors = $errors ?? array();
$notice = $notice ?? '';
?>
<?php if ( $notice ) : ?>
	<div class="appointdash-alert appointdash-alert--success"><?php echo esc_html( $notice ); ?></div>
<?php endif; ?>

<?php if ( ! empty( $errors ) ) : ?>
	<div class="appointdash-alert appointdash-alert--error">
		<ul class="appointdash-alert__list">
			<?php foreach ( $errors as $error ) : ?>
				<li><?php echo esc_html( $error ); ?></li>
			<?php endforeach; ?>
		</ul>
	</div>
<?php endif; ?>
