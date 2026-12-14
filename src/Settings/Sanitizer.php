<?php
/**
 * Settings validation and normalization.
 *
 * @package GeoBlock
 */

declare( strict_types = 1 );

namespace GeoBlock\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Turns arbitrary input into a complete, valid settings array.
 *
 * The result always contains every known key; unknown keys are dropped. Toggles
 * override the default only when their key exists in the input, so a partial
 * update through {@see Settings::update()} never flips unrelated switches.
 * Admin forms (task 03) therefore render a hidden "0" field next to every
 * checkbox: an unchecked box has to be submitted as an explicit false value.
 */
final class Sanitizer {

	/**
	 * ISO 3166-1 alpha-2 codes accepted in the country list.
	 *
	 * Moved to GeoBlock\Geo\CountryList in task 05 so names and codes live in
	 * one place.
	 */
	private const COUNTRY_CODES = 'AD AE AF AG AI AL AM AO AQ AR AS AT AU AW AX AZ BA BB BD BE BF BG BH BI '
		. 'BJ BL BM BN BO BQ BR BS BT BV BW BY BZ CA CC CD CF CG CH CI CK CL CM CN '
		. 'CO CR CU CV CW CX CY CZ DE DJ DK DM DO DZ EC EE EG EH ER ES ET FI FJ FK '
		. 'FM FO FR GA GB GD GE GF GG GH GI GL GM GN GP GQ GR GS GT GU GW GY HK HM '
		. 'HN HR HT HU ID IE IL IM IN IO IQ IR IS IT JE JM JO JP KE KG KH KI KM KN '
		. 'KP KR KW KY KZ LA LB LC LI LK LR LS LT LU LV LY MA MC MD ME MF MG MH MK '
		. 'ML MM MN MO MP MQ MR MS MT MU MV MW MX MY MZ NA NC NE NF NG NI NL NO NP '
		. 'NR NU NZ OM PA PE PF PG PH PK PL PM PN PR PS PT PW PY QA RE RO RS RU RW '
		. 'SA SB SC SD SE SG SH SI SJ SK SL SM SN SO SR SS ST SV SX SY SZ TC TD TF '
		. 'TG TH TJ TK TL TM TN TO TR TT TV TW TZ UA UG UM US UY UZ VA VC VE VG VI '
		. 'VN VU WF WS YE YT ZA ZM ZW';

	/**
	 * Accepted access modes.
	 */
	private const MODES = array( 'allow', 'block' );

	/**
	 * Accepted behaviour when the country cannot be resolved.
	 */
	private const FAIL_MODES = array( 'open', 'closed' );

	/**
	 * Accepted HTTP statuses for the fallback response.
	 */
	private const FALLBACK_STATUSES = array( 403, 404 );

	/**
	 * Accepted redirect URL schemes.
	 */
	private const URL_SCHEMES = array( 'http', 'https' );

	/**
	 * Lowest accepted log retention in days.
	 */
	private const RETENTION_MIN = 1;

	/**
	 * Highest accepted log retention in days.
	 */
	private const RETENTION_MAX = 365;

	/**
	 * Upper bound for the trusted IP list, protects the option from abuse.
	 */
	private const MAX_TRUSTED_IPS = 500;

	/**
	 * Validates and normalises a complete settings array.
	 *
	 * @param array<string, mixed> $input Raw input, usually a settings form post.
	 *
	 * @return array<string, mixed> Complete settings array.
	 */
	public static function sanitize( array $input ): array {
		$defaults = Settings::defaults();

		return array(
			'enabled'            => self::toggle( $input, 'enabled', $defaults['enabled'] ),
			'mode'               => self::choice( $input, 'mode', self::MODES, $defaults['mode'] ),
			'countries'          => self::countries( $input['countries'] ?? null, $defaults['countries'] ),
			'redirect_url'       => self::redirect_url( $input['redirect_url'] ?? null, $defaults['redirect_url'] ),
			'fallback_status'    => self::fallback_status( $input['fallback_status'] ?? null, $defaults['fallback_status'] ),
			'areas'              => self::areas( $input['areas'] ?? array(), $defaults['areas'] ),
			'bypass'             => self::bypass( $input['bypass'] ?? array(), $defaults['bypass'] ),
			'fail_mode'          => self::choice( $input, 'fail_mode', self::FAIL_MODES, $defaults['fail_mode'] ),
			'log_enabled'        => self::toggle( $input, 'log_enabled', $defaults['log_enabled'] ),
			'log_retention_days' => self::retention_days( $input['log_retention_days'] ?? null, $defaults['log_retention_days'] ),
			'db_path'            => self::database_path( $input['db_path'] ?? null, $defaults['db_path'] ),
		);
	}

	/**
	 * Reads a top level toggle, keeping the default when the key is absent.
	 *
	 * @param array<string, mixed> $input    Input array.
	 * @param string               $key      Option key.
	 * @param bool                 $fallback Value used when the key is missing.
	 *
	 * @return bool
	 */
	private static function toggle( array $input, string $key, bool $fallback ): bool {
		if ( ! array_key_exists( $key, $input ) ) {
			return $fallback;
		}

		return self::to_bool( $input[ $key ] );
	}

	/**
	 * Converts loose form input into a boolean.
	 *
	 * @param mixed $value Raw value.
	 *
	 * @return bool
	 */
	private static function to_bool( mixed $value ): bool {
		if ( is_bool( $value ) ) {
			return $value;
		}

		if ( is_int( $value ) || is_float( $value ) ) {
			return 0.0 !== (float) $value;
		}

		if ( is_string( $value ) ) {
			return in_array( strtolower( trim( $value ) ), array( '1', 'true', 'yes', 'on' ), true );
		}

		return false;
	}

	/**
	 * Reads an enumerated string value.
	 *
	 * @param array<string, mixed> $input    Input array.
	 * @param string               $key      Option key.
	 * @param string[]             $allowed  Accepted values.
	 * @param string               $fallback Value used when the input is not allowed.
	 *
	 * @return string
	 */
	private static function choice( array $input, string $key, array $allowed, string $fallback ): string {
		if ( ! isset( $input[ $key ] ) || ! is_string( $input[ $key ] ) ) {
			return $fallback;
		}

		$value = strtolower( trim( $input[ $key ] ) );

		if ( ! in_array( $value, $allowed, true ) ) {
			return $fallback;
		}

		return $value;
	}

	/**
	 * Normalises the country list to unique, sorted ISO2 codes.
	 *
	 * An explicitly empty list is preserved (blocking or allowing nobody is a
	 * deliberate configuration); a list made only of unknown codes falls back
	 * to the default so that garbage input cannot wipe the setting.
	 *
	 * @param mixed    $value    Raw value.
	 * @param string[] $fallback Default country list.
	 *
	 * @return string[]
	 */
	private static function countries( mixed $value, array $fallback ): array {
		if ( ! is_array( $value ) ) {
			return $fallback;
		}

		$allowed   = array_flip( explode( ' ', self::COUNTRY_CODES ) );
		$countries = array();

		foreach ( $value as $country ) {
			if ( ! is_string( $country ) ) {
				continue;
			}

			$code = strtoupper( trim( $country ) );

			if ( isset( $allowed[ $code ] ) ) {
				$countries[ $code ] = $code;
			}
		}

		if ( array() === $countries ) {
			return array() === $value ? array() : $fallback;
		}

		$countries = array_values( $countries );
		sort( $countries );

		return $countries;
	}

	/**
	 * Normalises the trusted IP / CIDR list.
	 *
	 * Invalid entries are dropped instead of blocking the whole save, and the
	 * list is deduplicated while keeping the submitted order.
	 *
	 * @param mixed $value Raw value, an array or a newline separated string.
	 *
	 * @return string[]
	 */
	private static function trusted_ips( mixed $value ): array {
		if ( is_string( $value ) ) {
			$parts = preg_split( '/[\s,]+/', $value, -1, PREG_SPLIT_NO_EMPTY );

			if ( false === $parts ) {
				return array();
			}

			$value = $parts;
		}

		if ( ! is_array( $value ) ) {
			return array();
		}

		$ips = array();

		foreach ( $value as $entry ) {
			if ( ! is_string( $entry ) ) {
				continue;
			}

			$normalized = self::ip_or_cidr( trim( $entry ) );

			if ( '' === $normalized || isset( $ips[ $normalized ] ) ) {
				continue;
			}

			$ips[ $normalized ] = $normalized;

			if ( count( $ips ) >= self::MAX_TRUSTED_IPS ) {
				break;
			}
		}

		return array_values( $ips );
	}

	/**
	 * Accepts a single IP address or a CIDR block with a valid prefix length.
	 *
	 * Full binary matching of request IP against these entries is task 04
	 * (IpMatcher); this only rejects values that can never match.
	 *
	 * @param string $entry Trimmed entry.
	 *
	 * @return string Normalised entry, or an empty string when invalid.
	 */
	private static function ip_or_cidr( string $entry ): string {
		if ( '' === $entry ) {
			return '';
		}

		if ( false !== filter_var( $entry, FILTER_VALIDATE_IP ) ) {
			return $entry;
		}

		if ( 1 !== preg_match( '#^([0-9a-fA-F:.]+)/([0-9]{1,3})$#', $entry, $matches ) ) {
			return '';
		}

		$ip     = $matches[1];
		$prefix = (int) $matches[2];

		if ( false !== filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
			return $prefix <= 32 ? $ip . '/' . $prefix : '';
		}

		if ( false !== filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ) {
			return $prefix <= 128 ? $ip . '/' . $prefix : '';
		}

		return '';
	}

	/**
	 * Normalises the fallback HTTP status.
	 *
	 * @param mixed $value    Raw value.
	 * @param int   $fallback Default status.
	 *
	 * @return int 403 or 404.
	 */
	private static function fallback_status( mixed $value, int $fallback ): int {
		$status = absint( $value );

		if ( in_array( $status, self::FALLBACK_STATUSES, true ) ) {
			return $status;
		}

		return in_array( $fallback, self::FALLBACK_STATUSES, true ) ? $fallback : 403;
	}

	/**
	 * Normalises the log retention window.
	 *
	 * A zero or non-numeric value is treated as "not submitted" and keeps the
	 * default; anything else is clamped to the supported range.
	 *
	 * @param mixed $value    Raw value.
	 * @param int   $fallback Default retention in days.
	 *
	 * @return int
	 */
	private static function retention_days( mixed $value, int $fallback ): int {
		$days = absint( $value );

		if ( 0 === $days ) {
			$days = $fallback;
		}

		return max( self::RETENTION_MIN, min( self::RETENTION_MAX, $days ) );
	}

	/**
	 * Keeps only known areas, preserving the submitted state of each one.
	 *
	 * @param mixed               $value    Raw value.
	 * @param array<string, bool> $fallback Default area map.
	 *
	 * @return array<string, bool>
	 */
	private static function areas( mixed $value, array $fallback ): array {
		$source = is_array( $value ) ? $value : array();
		$areas  = array();

		foreach ( $fallback as $name => $enabled ) {
			$areas[ $name ] = array_key_exists( $name, $source ) ? self::to_bool( $source[ $name ] ) : $enabled;
		}

		return $areas;
	}

	/**
	 * Normalises the bypass group.
	 *
	 * @param mixed                $value    Raw value.
	 * @param array<string, mixed> $fallback Default bypass group.
	 *
	 * @return array<string, mixed>
	 */
	private static function bypass( mixed $value, array $fallback ): array {
		$source     = is_array( $value ) ? $value : array();
		$capability = $fallback['capability'];

		if ( isset( $source['capability'] ) && is_string( $source['capability'] ) ) {
			$capability = sanitize_key( $source['capability'] );
		}

		if ( 1 !== preg_match( '/^[a-z_]+$/', $capability ) ) {
			$capability = $fallback['capability'];
		}

		$trusted_ips = $fallback['trusted_ips'];

		if ( array_key_exists( 'trusted_ips', $source ) ) {
			$trusted_ips = self::trusted_ips( $source['trusted_ips'] );
		}

		return array(
			'logged_in'   => array_key_exists( 'logged_in', $source ) ? self::to_bool( $source['logged_in'] ) : $fallback['logged_in'],
			'capability'  => $capability,
			'trusted_ips' => $trusted_ips,
			'search_bots' => array_key_exists( 'search_bots', $source ) ? self::to_bool( $source['search_bots'] ) : $fallback['search_bots'],
		);
	}

	/**
	 * Validates the redirect target.
	 *
	 * External hosts are allowed on purpose (D14); the scheme is restricted to
	 * http and https and a host is mandatory.
	 *
	 * @param mixed  $value    Raw value.
	 * @param string $fallback Default value.
	 *
	 * @return string Empty string when no redirect should happen.
	 */
	private static function redirect_url( mixed $value, string $fallback ): string {
		if ( ! is_string( $value ) ) {
			return $fallback;
		}

		$url = esc_url_raw( trim( $value ) );

		if ( '' === $url ) {
			return '';
		}

		$scheme = wp_parse_url( $url, PHP_URL_SCHEME );

		if ( ! is_string( $scheme ) || ! in_array( strtolower( $scheme ), self::URL_SCHEMES, true ) ) {
			return '';
		}

		$host = wp_parse_url( $url, PHP_URL_HOST );

		if ( ! is_string( $host ) || '' === $host ) {
			return '';
		}

		return $url;
	}

	/**
	 * Validates the MaxMind database path.
	 *
	 * Text level validation only: the file must end with .mmdb, must not
	 * contain traversal segments and must live inside the uploads directory.
	 * The canonical path and readability check happen when the database is
	 * opened (task 05).
	 *
	 * @param mixed  $value    Raw value.
	 * @param string $fallback Default value.
	 *
	 * @return string Empty string when no usable path was submitted.
	 */
	private static function database_path( mixed $value, string $fallback ): string {
		if ( ! is_string( $value ) ) {
			return $fallback;
		}

		$path = wp_normalize_path( trim( sanitize_text_field( $value ) ) );

		if ( '' === $path ) {
			return $fallback;
		}

		if ( '.mmdb' !== strtolower( substr( $path, -5 ) ) ) {
			return $fallback;
		}

		if ( 1 === preg_match( '#(^|/)\.\.(/|$)#', $path ) ) {
			return $fallback;
		}

		$uploads = wp_get_upload_dir();
		$basedir = is_array( $uploads ) && isset( $uploads['basedir'] )
			? wp_normalize_path( (string) $uploads['basedir'] )
			: '';

		if ( '' === $basedir || 0 !== strpos( $path, trailingslashit( $basedir ) ) ) {
			return $fallback;
		}

		return $path;
	}
}
