<?php
/**
 * Fullscreen app shell: mobile top bar + left sidebar.
 *
 * @var array<int, array{slug:string,label:string,icon:string,url:string,pro_locked?:bool}> $items
 * @var string $current_page
 * @var string $wp_url
 * @var bool   $show_sign_out
 * @var string $sign_out_url
 * @var bool   $show_back_to_wp
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- View variables are extracted into this template's scope by View::render(); they are not globals. Functions and hooks here are prefixed.

$show_sign_out   = ! empty( $show_sign_out );
$show_back_to_wp = ! isset( $show_back_to_wp ) || ! empty( $show_back_to_wp );
$sign_out_url    = isset( $sign_out_url ) ? (string) $sign_out_url : wp_logout_url( home_url( '/' ) );
?>
<div class="appointdash-app-topbar" id="appointdash-app-topbar">
	<button type="button" class="appointdash-app-menu-toggle" id="appointdash-app-menu-toggle" aria-controls="appointdash-app-sidebar" aria-expanded="false" aria-label="<?php esc_attr_e( 'Open menu', 'appointdash' ); ?>">
		<span class="dashicons dashicons-menu-alt3" aria-hidden="true"></span>
	</button>
	<div class="appointdash-app-topbar__brand">
		<span class="dashicons dashicons-calendar-alt" aria-hidden="true"></span>
		<span><?php esc_html_e( 'AppointDash', 'appointdash' ); ?></span>
	</div>
</div>

<div class="appointdash-app-overlay" id="appointdash-app-overlay" hidden></div>

<aside class="appointdash-app-sidebar" id="appointdash-app-sidebar" aria-label="<?php esc_attr_e( 'AppointDash navigation', 'appointdash' ); ?>">
	<div class="appointdash-app-sidebar__brand">
		<span class="appointdash-app-sidebar__logo dashicons dashicons-calendar-alt" aria-hidden="true"></span>
		<div class="appointdash-app-sidebar__brand-text">
			<span class="appointdash-app-sidebar__title"><?php esc_html_e( 'AppointDash', 'appointdash' ); ?></span>
			<span class="appointdash-app-sidebar__subtitle"><?php esc_html_e( 'Booking admin', 'appointdash' ); ?></span>
		</div>
		<button type="button" class="appointdash-app-sidebar__close" id="appointdash-app-menu-close" aria-label="<?php esc_attr_e( 'Close menu', 'appointdash' ); ?>">
			<span class="dashicons dashicons-no-alt" aria-hidden="true"></span>
		</button>
	</div>

	<nav class="appointdash-app-nav">
		<ul class="appointdash-app-nav__list">
			<?php foreach ( $items as $item ) : ?>
				<?php
				$is_active  = $current_page === $item['slug'];
				$link_class = 'appointdash-app-nav__link';
				if ( $is_active ) {
					$link_class .= ' is-active';
				}
				?>
				<li class="appointdash-app-nav__item">
					<a
						href="<?php echo esc_url( $item['url'] ); ?>"
						class="<?php echo esc_attr( $link_class ); ?>"
						<?php echo $is_active ? ' aria-current="page"' : ''; ?>
					>
						<span class="dashicons <?php echo esc_attr( $item['icon'] ); ?>" aria-hidden="true"></span>
						<span class="appointdash-app-nav__label"><?php echo esc_html( $item['label'] ); ?></span>
					</a>
				</li>
			<?php endforeach; ?>
		</ul>
	</nav>

	<div class="appointdash-app-sidebar__footer">
		<?php if ( $show_back_to_wp ) : ?>
			<a class="appointdash-app-nav__link appointdash-app-nav__link--muted" href="<?php echo esc_url( $wp_url ); ?>">
				<span class="dashicons dashicons-wordpress-alt" aria-hidden="true"></span>
				<span class="appointdash-app-nav__label"><?php esc_html_e( 'Back to WordPress', 'appointdash' ); ?></span>
			</a>
		<?php endif; ?>
		<?php if ( $show_sign_out ) : ?>
			<a class="appointdash-app-nav__link appointdash-app-nav__link--muted" href="<?php echo esc_url( $sign_out_url ); ?>">
				<span class="dashicons dashicons-migrate" aria-hidden="true"></span>
				<span class="appointdash-app-nav__label"><?php esc_html_e( 'Sign out', 'appointdash' ); ?></span>
			</a>
		<?php endif; ?>
	</div>
</aside>
