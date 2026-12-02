<?php
/**
 * Small brand-colored badge icons for payment gateways, shown next to "Pay with X" so the
 * gateway choice (payment link page, widget/portal checkout) reads like a real checkout
 * instead of plain text buttons. Self-contained inline SVG — no external logo requests,
 * so we don't hotlink a gateway's trademarked artwork.
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Domain\Payment;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class GatewayBranding {

	/**
	 * Trusted, internally-generated markup — safe to echo raw (not user input).
	 */
	public static function icon_svg( string $gateway_id ): string {
		switch ( $gateway_id ) {
			case 'stripe':
				return '<svg viewBox="0 0 24 24" width="22" height="22" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false">'
					. '<rect width="24" height="24" rx="6" fill="#635bff"/>'
					. '<text x="12" y="16.7" text-anchor="middle" font-family="Georgia,\'Times New Roman\',serif" font-size="13" font-weight="700" font-style="italic" fill="#fff">S</text>'
					. '</svg>';


			default:
				return '<svg viewBox="0 0 24 24" width="22" height="22" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false">'
					. '<rect width="24" height="24" rx="6" fill="#555"/>'
					. '<text x="12" y="16.5" text-anchor="middle" font-family="Arial,sans-serif" font-size="12" font-weight="800" fill="#fff">$</text>'
					. '</svg>';
		}
	}
}
