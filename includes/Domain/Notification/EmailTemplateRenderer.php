<?php
/**
 * Email template renderer shell.
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Domain\Notification;

use AmtekBooking\Database\Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Loads templates and replaces {placeholders}.
 */
final class EmailTemplateRenderer {

	/**
	 * @param array<string,string> $placeholders Token => value.
	 */
	public function render( string $template_key, array $placeholders ): ?array {
		global $wpdb;

		$table = Schema::table_name( 'email_templates' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table; booking data must stay uncached.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT subject, body, is_enabled FROM %i WHERE template_key = %s',
				$table,
				$template_key
			)
		);

		if ( ! $row || ! (int) $row->is_enabled ) {
			return null;
		}

		return array(
			'subject' => $this->replace_tokens( (string) $row->subject, $placeholders ),
			'body'    => $this->replace_tokens( (string) $row->body, $placeholders ),
		);
	}

	/**
	 * @param array<string,string> $placeholders Token => value.
	 */
	private function replace_tokens( string $text, array $placeholders ): string {
		return TokenReplacer::replace( $text, $placeholders );
	}
}

