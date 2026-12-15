<?php
/**
 * Bypass rules for the request gatekeeper.
 *
 * @package GeoBlock
 */

declare( strict_types = 1 );

namespace GeoBlock\Http;

use GeoBlock\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Decides whether a request skips the country check.
 *
 * Bypass checks run before any GeoIP lookup so logged in staff, trusted
 * addresses and (deliberately weak, SEO-only) search engine bots never pay
 * for opening the database.
 */
final class BypassChecker {

	/**
	 * Substrings identifying search engine crawlers in the User-Agent.
	 *
	 * Matching the User-Agent is trivially spoofable. It exists to keep
	 * search indexes alive when the site enables the default allow list, not
	 * as a security control (D5).
	 */
	private const SEARCH_BOTS = array(
		'googlebot',
		'bingbot',
		'duckduckbot',
		'yandex',
		'applebot',
		'baidu',
	);

	/**
	 * Checks whether the request should bypass the country rule.
	 *
	 * The optional context array makes unit testing possible without a
	 * WordPress user or superglobals:
	 * - user_agent: string replacing $_SERVER['HTTP_USER_AGENT']
	 * - logged_in:  bool replacing is_user_logged_in()
	 * - can_bypass: bool replacing current_user_can( capability )
	 *
	 * @param string               $ip      Client IP address.
	 * @param string               $area    Request area name.
	 * @param array<string, mixed> $context Optional request overrides for tests.
	 *
	 * @return bool True when the request skips country resolution.
	 */
	public static function shouldBypass( string $ip, string $area, array $context = array() ): bool {
		/**
		 * Filters whether a request bypasses the geographic check.
		 *
		 * @param bool   $bypass Default false.
		 * @param string $ip     Client IP address.
		 * @param string $area   Request area name.
		 */
		if ( (bool) apply_filters( 'geob_bypass', false, $ip, $area ) ) {
			return true;
		}

		if ( Settings::searchBots() && self::isSearchBot( self::userAgent( $context ) ) ) {
			return true;
		}

		if ( Settings::bypassLoggedIn() ) {
			$logged_in = array_key_exists( 'logged_in', $context )
				? (bool) $context['logged_in']
				: is_user_logged_in();

			if ( $logged_in ) {
				$can_bypass = array_key_exists( 'can_bypass', $context )
					? (bool) $context['can_bypass']
					: current_user_can( Settings::bypassCapability() );

				if ( $can_bypass ) {
					return true;
				}
			}
		}

		$matcher = new IpMatcher();

		return $matcher->matchesAny( $ip, Settings::trustedIps() );
	}

	/**
	 * Returns the User-Agent for the request.
	 *
	 * @param array<string, mixed> $context Optional request overrides.
	 *
	 * @return string
	 */
	private static function userAgent( array $context ): string {
		if ( array_key_exists( 'user_agent', $context ) ) {
			return is_string( $context['user_agent'] ) ? $context['user_agent'] : '';
		}

		$raw_user_agent = '';

		if ( isset( $_SERVER['HTTP_USER_AGENT'] ) && is_string( $_SERVER['HTTP_USER_AGENT'] ) ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Read-only bot substring match; never stored or output.
			$raw_user_agent = wp_unslash( $_SERVER['HTTP_USER_AGENT'] );
		}

		return $raw_user_agent;
	}

	/**
	 * Checks whether a User-Agent identifies a supported search crawler.
	 *
	 * @param string $user_agent Raw User-Agent header.
	 *
	 * @return bool
	 */
	private static function isSearchBot( string $user_agent ): bool {
		if ( '' === $user_agent ) {
			return false;
		}

		$user_agent = strtolower( $user_agent );

		foreach ( self::SEARCH_BOTS as $bot ) {
			if ( str_contains( $user_agent, $bot ) ) {
				return true;
			}
		}

		return false;
	}
}
