<?php
/**
 * {placeholder} substitution shared by every notification channel.
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Domain\Notification;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class TokenReplacer {

	/**
	 * @param array<string,string> $placeholders Token name (without braces) => value.
	 */
	public static function replace( string $text, array $placeholders ): string {
		foreach ( $placeholders as $key => $value ) {
			$token = '{' . $key . '}';
			$value = (string) $value;

			if ( '' === $value ) {
				// Drop the token and a following newline so a dedicated `{meeting_link}`
				// line leaves no blank row when the booking has no join URL.
				$text = str_replace(
					array( $token . "\r\n", $token . "\n", $token ),
					'',
					$text
				);
				continue;
			}

			$text = str_replace( $token, $value, $text );
		}

		return $text;
	}
}
