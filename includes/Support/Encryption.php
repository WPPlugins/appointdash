<?php
/**
 * Symmetric encryption helpers for secrets and OAuth tokens.
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Support;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Encrypts/decrypts values using OpenSSL AES-256-CBC.
 * Key material comes from the plugin's own secret (see Secret), never WordPress salts.
 */
final class Encryption {

	private const CIPHER = 'AES-256-CBC';

	public static function encrypt( string $plaintext ): string {
		if ( '' === $plaintext ) {
			return '';
		}

		if ( ! function_exists( 'openssl_encrypt' ) ) {
			Logger::error( 'OpenSSL unavailable; storing value without encryption is blocked.' );
			return '';
		}

		$iv = random_bytes( 16 );
		$encrypted = openssl_encrypt( $plaintext, self::CIPHER, self::key(), OPENSSL_RAW_DATA, $iv );
		if ( false === $encrypted ) {
			return '';
		}

		return base64_encode( $iv . $encrypted ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Stores binary ciphertext of saved API keys as text; not code obfuscation.
	}

	public static function decrypt( string $payload ): string {
		if ( '' === $payload ) {
			return '';
		}

		if ( ! function_exists( 'openssl_decrypt' ) ) {
			return '';
		}

		$raw = base64_decode( $payload, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Reads back the ciphertext written by encrypt(); not code obfuscation.
		if ( false === $raw || strlen( $raw ) < 17 ) {
			return '';
		}

		$iv        = substr( $raw, 0, 16 );
		$ciphertext = substr( $raw, 16 );
		$plain     = openssl_decrypt( $ciphertext, self::CIPHER, self::key(), OPENSSL_RAW_DATA, $iv );

		return false === $plain ? '' : $plain;
	}

	private static function key(): string {
		return hash_hmac( 'sha256', 'encryption-key', Secret::get(), true );
	}
}
