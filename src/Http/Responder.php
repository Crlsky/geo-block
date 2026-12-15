<?php
/**
 * Blocked request response.
 *
 * @package GeoBlock
 */

declare( strict_types = 1 );

namespace GeoBlock\Http;

use GeoBlock\Log\Logger;
use GeoBlock\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Delivers the response for a blocked request.
 *
 * A same-host redirect target is excluded from blocking so the visitor can
 * actually see the target page; the geob=1 marker protects against loops on
 * every other URL. When no valid redirect target exists, an error page with
 * the configured status (403 or 404) is rendered from the plugin template.
 */
final class Responder {

	/**
	 * Handles a blocked request.
	 *
	 * @param string      $area    Request area name.
	 * @param string|null $country Resolved country code.
	 * @param string      $reason  Block reason for logging.
	 *
	 * @return void
	 */
	public static function blocked( string $area, ?string $country, string $reason ): void {
		$target      = Redirector::target();
		$request_uri = self::requestUri();

		if ( null !== $target && Redirector::isSameTarget( $target, $request_uri ) ) {
			return;
		}

		/**
		 * Fires when a request is actually being blocked.
		 *
		 * @param string      $area    Request area name.
		 * @param string|null $country Resolved country code.
		 * @param string      $reason  Block reason for logging.
		 */
		do_action( 'geob_blocked', $area, $country, $reason );

		Logger::log(
			array(
				'area'    => $area,
				'country' => $country ?? '',
				'reason'  => $reason,
			)
		);

		if ( self::hasLoopMarker() || null === $target ) {
			self::renderError();

			return;
		}

		Redirector::redirect( $target );
	}

	/**
	 * Returns the path of the error page template.
	 *
	 * A theme may override geo-block/blocked.php; the plugin template is the
	 * fallback. The final path is filterable through geob_blocked_template.
	 *
	 * @return string
	 */
	public static function templatePath(): string {
		$default  = GEOB_DIR . 'templates/blocked.php';
		$template = locate_template( 'geo-block/blocked.php' );

		if ( ! is_string( $template ) || '' === $template ) {
			$template = $default;
		}

		$filtered = apply_filters( 'geob_blocked_template', $template );

		return is_string( $filtered ) && '' !== $filtered ? $filtered : $template;
	}

	/**
	 * Renders the fallback error page and terminates the request.
	 *
	 * @return void
	 */
	private static function renderError(): void {
		$message = apply_filters(
			'geob_blocked_message',
			__( 'This website is not available in your region.', 'geo-block' )
		);

		$geob_message   = is_string( $message ) ? $message : '';
		$geob_language  = (string) get_bloginfo( 'language' );
		$geob_site_name = (string) get_bloginfo( 'name' );
		$geob_home_url  = home_url( '/' );
		$geob_template  = self::templatePath();

		status_header( Settings::fallbackStatus() );
		nocache_headers();
		header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0' );
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'Content-Type: text/html; charset=utf-8' );

		if ( is_readable( $geob_template ) ) {
			include $geob_template;
		}

		exit;
	}

	/**
	 * Returns the current request URI.
	 *
	 * @return string
	 */
	private static function requestUri(): string {
		if ( ! isset( $_SERVER['REQUEST_URI'] ) || ! is_string( $_SERVER['REQUEST_URI'] ) ) {
			return '';
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Used only for same-host target comparison, never output.
		return wp_unslash( $_SERVER['REQUEST_URI'] );
	}

	/**
	 * Checks whether the request carries the geob=1 loop marker.
	 *
	 * @return bool
	 */
	private static function hasLoopMarker(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only loop marker, not a state change.
		if ( ! isset( $_GET['geob'] ) || ! is_string( $_GET['geob'] ) ) {
			return false;
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.NonceVerification.Recommended -- Strict comparison with a fixed read-only marker value.
		return '1' === wp_unslash( $_GET['geob'] );
	}
}
