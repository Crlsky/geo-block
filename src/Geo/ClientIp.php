<?php
/**
 * Client IP resolution.
 *
 * @package GeoBlock
 */

declare( strict_types = 1 );

namespace GeoBlock\Geo;

use GeoBlock\Http\IpMatcher;

defined( 'ABSPATH' ) || exit;

/**
 * Resolves the visitor IP address from the request.
 *
 * REMOTE_ADDR is the only default source (D13). The site runs without a proxy
 * or CDN, so forwarding headers are spoofable and are never consulted; wiring
 * one is a deliberate decision made through the geob_client_ip filter.
 */
final class ClientIp {

	/**
	 * Returns the normalised client IP address.
	 *
	 * @return string|null Null when the address is missing or malformed.
	 */
	public static function get(): ?string {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated by IpMatcher::normalize().
		$raw = isset( $_SERVER['REMOTE_ADDR'] ) && is_string( $_SERVER['REMOTE_ADDR'] ) ? wp_unslash( $_SERVER['REMOTE_ADDR'] ) : '';
		$ip  = IpMatcher::normalize( $raw );

		/**
		 * Filters the client IP address.
		 *
		 * The default source is REMOTE_ADDR only (D13). Returning a value from
		 * a request header is an explicit owner decision: X-Forwarded-For is
		 * spoofable when no trusted proxy sits in front of the site.
		 *
		 * @param string|null $ip  Normalised address, or null when unavailable.
		 * @param string      $raw Raw REMOTE_ADDR value.
		 */
		$filtered = apply_filters( 'geob_client_ip', $ip, $raw );

		if ( ! is_string( $filtered ) ) {
			return null;
		}

		return IpMatcher::normalize( $filtered );
	}

	/**
	 * Checks whether an address is private, loopback, link-local or reserved.
	 *
	 * Used for diagnostics and log context only, never as the decision to
	 * block: an unresolvable country is governed by the fail mode setting.
	 *
	 * @param string $ip Address to classify.
	 *
	 * @return bool False for public addresses and for invalid input.
	 */
	public static function isPrivate( string $ip ): bool {
		$normalized = IpMatcher::normalize( $ip );

		if ( null === $normalized ) {
			return false;
		}

		return false === filter_var(
			$normalized,
			FILTER_VALIDATE_IP,
			FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
		);
	}
}
