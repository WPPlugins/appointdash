<?php
/**
 * Static note. It takes no view variables and does not change what this plugin can do.
 *
 * @package AmtekBooking
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$appointdash_more_url = 'https://appointdash.com/pricing';
?>
<div class="appointdash-card" id="appointdash-more-note">
	<div class="appointdash-card__header">
		<h2><?php esc_html_e( 'More from AppointDash', 'appointdash' ); ?></h2>
	</div>
	<div class="appointdash-card__body">
		<p class="appointdash-help" style="margin-top:0;">
			<?php esc_html_e( 'More booking tools are sold separately. Everything in this plugin is included and keeps working on its own.', 'appointdash' ); ?>
		</p>
		<p class="appointdash-form-actions" style="margin-bottom:0;">
			<a class="button appointdash-btn-outline" href="<?php echo esc_url( $appointdash_more_url ); ?>" target="_blank" rel="noopener noreferrer">
				<?php esc_html_e( 'Learn more', 'appointdash' ); ?>
			</a>
		</p>
	</div>
</div>
