<?php
/**
 * Booking widget shortcode.
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Frontend;

use AmtekBooking\Database\Repositories\SettingsRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Shortcodes {

	private SettingsRepository $settings;

	public function __construct() {
		$this->settings = new SettingsRepository();
	}

	public function register(): void {
		$this->migrate_legacy_portal_shortcodes();

		$configured = (string) $this->settings->get( 'shortcode_slug', 'appointdash_booking_widget' );
		$widget_slugs = array_unique(
			array_filter(
				array(
					$configured,
					'appointdash_booking_widget',
					// Saved installs may still use the original widget tag from settings.
					'booking_widget',
				)
			)
		);

		foreach ( $widget_slugs as $slug ) {
			add_shortcode( $slug, array( $this, 'render_booking_widget' ) );
		}

		add_shortcode( 'appointdash_booking_portal', array( $this, 'render_customer_portal' ) );
		add_shortcode( 'appointdash_booking_dashboard', array( $this, 'render_customer_portal' ) );

		add_filter( 'the_content', array( $this, 'rewrite_legacy_portal_shortcodes' ), 9 );
		add_filter( 'widget_text_content', array( $this, 'rewrite_legacy_portal_shortcodes' ), 9 );
		add_filter( 'widget_block_content', array( $this, 'rewrite_legacy_portal_shortcodes' ), 9 );

		add_action(
			'wp_enqueue_scripts',
			static function () use ( $widget_slugs ): void {
				if ( ! is_singular() ) {
					return;
				}

				$post = get_post();
				if ( ! $post || ! is_string( $post->post_content ) ) {
					return;
				}

				$content = $post->post_content;
				foreach ( $widget_slugs as $tag ) {
					if ( has_shortcode( $content, $tag ) ) {
						FrontendAssets::mark_for_enqueue();
						return;
					}
				}

				if ( has_shortcode( $content, 'appointdash_booking_portal' ) || has_shortcode( $content, 'appointdash_booking_dashboard' ) ) {
					FrontendAssets::mark_for_enqueue();
					return;
				}

				if ( str_contains( $content, '[booking_portal' ) || str_contains( $content, '[booking_dashboard' ) || str_contains( $content, '[/booking_portal' ) || str_contains( $content, '[/booking_dashboard' ) ) {
					FrontendAssets::mark_for_enqueue();
				}
			},
			5
		);
	}

	/**
	 * Map retired portal tags onto the prefixed shortcodes before WordPress parses them.
	 */
	public function rewrite_legacy_portal_shortcodes( string $content ): string {
		if ( '' === $content ) {
			return $content;
		}

		if (
			! str_contains( $content, '[booking_portal' )
			&& ! str_contains( $content, '[booking_dashboard' )
			&& ! str_contains( $content, '[/booking_portal' )
			&& ! str_contains( $content, '[/booking_dashboard' )
		) {
			return $content;
		}

		return str_replace(
			array(
				'[/booking_dashboard',
				'[/booking_portal',
				'[booking_dashboard',
				'[booking_portal',
			),
			array(
				'[/appointdash_booking_dashboard',
				'[/appointdash_booking_portal',
				'[appointdash_booking_dashboard',
				'[appointdash_booking_portal',
			),
			$content
		);
	}

	/**
	 * Rewrite stored portal shortcodes once so builders that call do_shortcode() directly keep working.
	 */
	private function migrate_legacy_portal_shortcodes(): void {
		if ( get_option( 'appointdash_legacy_portal_shortcodes_migrated' ) ) {
			return;
		}

		global $wpdb;

		$pairs = array(
			'[/booking_dashboard' => '[/appointdash_booking_dashboard',
			'[/booking_portal'    => '[/appointdash_booking_portal',
			'[booking_dashboard'  => '[appointdash_booking_dashboard',
			'[booking_portal'     => '[appointdash_booking_portal',
		);

		$failed = false;
		foreach ( $pairs as $from => $to ) {
			$like = '%' . $wpdb->esc_like( $from ) . '%';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$content_updated = $wpdb->query(
				$wpdb->prepare(
					'UPDATE %i SET post_content = REPLACE(post_content, %s, %s) WHERE post_content LIKE %s',
					$wpdb->posts,
					$from,
					$to,
					$like
				)
			);
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$excerpt_updated = $wpdb->query(
				$wpdb->prepare(
					'UPDATE %i SET post_excerpt = REPLACE(post_excerpt, %s, %s) WHERE post_excerpt LIKE %s',
					$wpdb->posts,
					$from,
					$to,
					$like
				)
			);
			if ( false === $content_updated || false === $excerpt_updated ) {
				$failed = true;
			}
		}

		$likes = array();
		foreach ( array_keys( $pairs ) as $from ) {
			$likes[] = '%' . $wpdb->esc_like( $from ) . '%';
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT meta_id, meta_value FROM %i WHERE meta_value LIKE %s OR meta_value LIKE %s OR meta_value LIKE %s OR meta_value LIKE %s',
				$wpdb->postmeta,
				$likes[0],
				$likes[1],
				$likes[2],
				$likes[3]
			)
		);

		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$value = (string) $row->meta_value;
				if ( is_serialized( $value ) ) {
					continue;
				}
				$updated = str_replace( array_keys( $pairs ), array_values( $pairs ), $value );
				if ( $updated === $value ) {
					continue;
				}
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->update(
					$wpdb->postmeta,
					array( 'meta_value' => $updated ),
					array( 'meta_id' => (int) $row->meta_id ),
					array( '%s' ),
					array( '%d' )
				);
			}
		}

		foreach ( array( 'widget_text', 'widget_custom_html', 'widget_block' ) as $option_name ) {
			$stored = get_option( $option_name, null );
			if ( ! is_array( $stored ) ) {
				continue;
			}
			$updated = $this->replace_legacy_portal_shortcodes_deep( $stored );
			if ( $updated !== $stored ) {
				update_option( $option_name, $updated );
			}
		}

		if ( ! $failed ) {
			update_option( 'appointdash_legacy_portal_shortcodes_migrated', '1', false );
		}
	}

	/**
	 * @param mixed $value Stored option value.
	 * @return mixed
	 */
	private function replace_legacy_portal_shortcodes_deep( $value ) {
		if ( is_string( $value ) ) {
			return $this->rewrite_legacy_portal_shortcodes( $value );
		}

		if ( ! is_array( $value ) ) {
			return $value;
		}

		foreach ( $value as $key => $item ) {
			$value[ $key ] = $this->replace_legacy_portal_shortcodes_deep( $item );
		}

		return $value;
	}

	/**
	 * @param array<string,string>|string $atts Shortcode attributes.
	 */
	public function render_booking_widget( $atts = array() ): string {
		FrontendAssets::mark_for_enqueue();

		$atts = shortcode_atts(
			array(
				'dashboard_page' => '',
			),
			is_array( $atts ) ? $atts : array(),
			'appointdash_booking_widget'
		);

		ob_start();
		View::render(
			'booking-widget',
			array(
				'dashboard_page_url' => $this->resolve_page_url( (string) $atts['dashboard_page'] ),
			)
		);
		return (string) ob_get_clean();
	}

	/**
	 * @param array<string,string>|string $atts Shortcode attributes.
	 */
	public function render_customer_portal( $atts = array() ): string {
		FrontendAssets::mark_for_enqueue();

		$atts = shortcode_atts(
			array(
				'booking_page' => '',
			),
			is_array( $atts ) ? $atts : array(),
			'appointdash_booking_dashboard'
		);

		ob_start();
		View::render(
			'customer-portal',
			array(
				'is_logged_in'      => is_user_logged_in(),
				'login_url'         => wp_login_url( get_permalink() ),
				'logout_url'        => wp_logout_url( get_permalink() ),
				'booking_page_url'  => $this->resolve_page_url( (string) $atts['booking_page'] ),
			)
		);
		return (string) ob_get_clean();
	}

	/**
	 * Resolve a shortcode page attribute (URL, path, slug, or ID) to a URL.
	 */
	private function resolve_page_url( string $value ): string {
		$value = trim( $value );
		if ( '' === $value ) {
			return '';
		}

		if ( preg_match( '#^https?://#i', $value ) ) {
			return esc_url_raw( $value );
		}

		if ( str_starts_with( $value, '/' ) ) {
			return esc_url_raw( home_url( $value ) );
		}

		if ( ctype_digit( $value ) ) {
			$url = get_permalink( (int) $value );
			return $url ? esc_url_raw( (string) $url ) : '';
		}

		$page = get_page_by_path( sanitize_title( $value ) );
		if ( $page instanceof \WP_Post ) {
			$url = get_permalink( $page );
			return $url ? esc_url_raw( (string) $url ) : '';
		}

		return esc_url_raw( home_url( '/' . ltrim( $value, '/' ) ) );
	}
}
