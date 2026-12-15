<?php
/**
 * Redirect target validation and 302 response.
 *
 * @package GeoBlock
 */

declare( strict_types = 1 );

namespace GeoBlock\Http;

use GeoBlock\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Builds and validates the redirect target and performs the 302 redirect.
 *
 * External hosts are allowed on purpose (D14), so the URL is validated here
 * before wp_redirect() instead of using wp_safe_redirect(). A same-host target
 * receives the geob=1 loop marker and its path is excluded from blocking by
 * the responder.
 */
final class Redirector {

	/**
	 * Returns the validated redirect target, or null when none is configured.
	 *
	 * @return string|null
	 */
	public static function target(): ?string {
		/** This filter is documented in the plugin README. */
		$raw = apply_filters( 'geob_redirect_url', Settings::redirectUrl() );

		if ( ! is_string( $raw ) ) {
			return null;
		}

		$url = trim( $raw );

		if ( '' === $url ) {
			return null;
		}

		$parts = wp_parse_url( $url );

		if ( ! is_array( $parts ) ) {
			return null;
		}

		$scheme = isset( $parts['scheme'] ) && is_string( $parts['scheme'] )
			? strtolower( $parts['scheme'] )
			: '';

		if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
			return null;
		}

		if ( ! isset( $parts['host'] ) || ! is_string( $parts['host'] ) || '' === $parts['host'] ) {
			return null;
		}

		return $url;
	}

	/**
	 * Checks whether a target points at the same host and path as the request.
	 *
	 * Host comparison is case-insensitive and includes the effective port;
	 * paths are decoded and compared without trailing slashes; query strings
	 * are ignored.
	 *
	 * @param string $target     Redirect target URL.
	 * @param string $requestUri Current request URI.
	 *
	 * @return bool
	 */
	public static function isSameTarget( string $target, string $requestUri ): bool {
		if ( '' === trim( $requestUri ) ) {
			return false;
		}

		$target_parts = wp_parse_url( $target );

		if ( ! is_array( $target_parts ) ) {
			return false;
		}

		$home_parts = wp_parse_url( home_url( '/' ) );

		if ( ! is_array( $home_parts ) ) {
			return false;
		}

		$target_host = self::hostAndPort( $target_parts );
		$home_host   = self::hostAndPort( $home_parts );

		if ( null === $target_host || $target_host !== $home_host ) {
			return false;
		}

		$target_path = isset( $target_parts['path'] ) && is_string( $target_parts['path'] )
			? rawurldecode( $target_parts['path'] )
			: '';

		$request_parts = wp_parse_url( $requestUri );
		$request_path  = is_array( $request_parts ) && isset( $request_parts['path'] ) && is_string( $request_parts['path'] )
			? rawurldecode( $request_parts['path'] )
			: '';

		return untrailingslashit( $target_path ) === untrailingslashit( $request_path );
	}

	/**
	 * Sends the 302 redirect and terminates the request.
	 *
	 * @param string $target Validated target URL.
	 *
	 * @return void
	 */
	public static function redirect( string $target ): void {
		$final = self::isSameHost( $target )
			? add_query_arg( 'geob', '1', $target )
			: $target;

		nocache_headers();
		header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0' );
		// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- Target is validated above and external hosts are explicitly allowed by D14.
		wp_redirect( $final, 302 );
		exit;
	}

	/**
	 * Checks whether a URL points at the current site host and port.
	 *
	 * @param string $url URL to inspect.
	 *
	 * @return bool
	 */
	private static function isSameHost( string $url ): bool {
		$parts = wp_parse_url( $url );
		$home  = wp_parse_url( home_url( '/' ) );

		if ( ! is_array( $parts ) || ! is_array( $home ) ) {
			return false;
		}

		$host = self::hostAndPort( $parts );
		$base = self::hostAndPort( $home );

		return null !== $host && $host === $base;
	}

	/**
	 * Lowercased host plus effective port, used for safe comparisons.
	 *
	 * @param array<string, mixed> $parts Parsed URL parts.
	 *
	 * @return string|null Null when the URL has no host.
	 */
	private static function hostAndPort( array $parts ): ?string {
		if ( ! isset( $parts['host'] ) || ! is_string( $parts['host'] ) || '' === $parts['host'] ) {
			return null;
		}

		$host = strtolower( $parts['host'] );
		$port = isset( $parts['port'] ) ? (int) $parts['port'] : null;

		if ( null === $port && isset( $parts['scheme'] ) && is_string( $parts['scheme'] ) ) {
			$scheme = strtolower( $parts['scheme'] );

			if ( 'http' === $scheme ) {
				$port = 80;
			} elseif ( 'https' === $scheme ) {
				$port = 443;
			}
		}

		return $host . ( null === $port ? '' : ':' . $port );
	}
}
