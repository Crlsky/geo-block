<?php
/**
 * Blocked request response.
 *
 * @package GeoBlock
 */

declare( strict_types = 1 );

namespace GeoBlock\Http;

defined( 'ABSPATH' ) || exit;

/**
 * Delivers the response for a blocked request.
 *
 * Temporary placeholder for task 07; the redirect 302, fallback 403/404
 * template and loop protection are implemented in task 08.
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
		/**
		 * Fires when a request is blocked, before the response is rendered.
		 *
		 * @param string      $area    Request area name.
		 * @param string|null $country Resolved country code.
		 * @param string      $reason  Block reason for logging.
		 */
		do_action( 'geob_blocked', $area, $country, $reason );
	}
}
