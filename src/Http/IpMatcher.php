<?php
/**
 * IP address and CIDR matching.
 *
 * @package GeoBlock
 */

declare( strict_types = 1 );

namespace GeoBlock\Http;

defined( 'ABSPATH' ) || exit;

/**
 * Binary IP / CIDR matcher working for IPv4 and IPv6.
 *
 * Addresses are compared as packed bytes from inet_pton(), never as strings,
 * so prefix lengths are exact and different IPv6 notations collapse to the
 * same value. IPv4-mapped IPv6 addresses (::ffff:192.0.2.1) are treated as
 * plain IPv4.
 */
final class IpMatcher {

	/**
	 * Longest accepted rule, keeps junk out of the settings textarea.
	 */
	private const MAX_RULE_LENGTH = 64;

	/**
	 * Longest accepted address string (IPv4-mapped IPv6 is 45 characters).
	 */
	private const MAX_ADDRESS_LENGTH = 45;

	/**
	 * Checks whether an address falls inside a single IP or CIDR rule.
	 *
	 * Rules from a different address family never match.
	 *
	 * @param string $ip   Address under test.
	 * @param string $rule Either a plain address or "address/prefix".
	 *
	 * @return bool
	 */
	public function matches( string $ip, string $rule ): bool {
		$address = self::parseAddress( $ip );
		$parsed  = self::parseRule( $rule );

		if ( null === $address || null === $parsed ) {
			return false;
		}

		if ( $address[1] !== $parsed[2] ) {
			return false;
		}

		$full_bytes = $parsed[1] >> 3;
		$spare_bits = $parsed[1] & 7;

		if ( $full_bytes > 0 && substr( $address[0], 0, $full_bytes ) !== substr( $parsed[0], 0, $full_bytes ) ) {
			return false;
		}

		if ( 0 === $spare_bits ) {
			return true;
		}

		$mask = ( 0xff << ( 8 - $spare_bits ) ) & 0xff;

		return ( ord( $address[0][ $full_bytes ] ) & $mask ) === ( ord( $parsed[0][ $full_bytes ] ) & $mask );
	}

	/**
	 * Checks whether an address matches any rule from the list.
	 *
	 * @param string   $ip    Address under test.
	 * @param string[] $rules List of rules; non-string entries are ignored.
	 *
	 * @return bool
	 */
	public function matchesAny( string $ip, array $rules ): bool {
		foreach ( $rules as $rule ) {
			if ( is_string( $rule ) && $this->matches( $ip, $rule ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Validates a rule before it is stored in the settings.
	 *
	 * @param string $rule Candidate rule.
	 *
	 * @return bool
	 */
	public static function isValidRule( string $rule ): bool {
		return null !== self::parseRule( $rule );
	}

	/**
	 * Returns the canonical text form of an address.
	 *
	 * IPv4-mapped IPv6 becomes IPv4, IPv6 is compressed and lower cased.
	 *
	 * @param string $ip Address in any accepted notation.
	 *
	 * @return string|null Null when the value is not an IP address.
	 */
	public static function normalize( string $ip ): ?string {
		$address = self::parseAddress( $ip );

		if ( null === $address ) {
			return null;
		}

		$text = inet_ntop( $address[0] );

		return false === $text ? null : $text;
	}

	/**
	 * Returns the canonical text form of a rule.
	 *
	 * A missing prefix stays missing, an explicit "/32" or "/128" is kept.
	 *
	 * @param string $rule Candidate rule.
	 *
	 * @return string|null Null when the rule is invalid.
	 */
	public static function normalizeRule( string $rule ): ?string {
		$parsed = self::parseRule( $rule );

		if ( null === $parsed ) {
			return null;
		}

		$text = inet_ntop( $parsed[0] );

		if ( false === $text ) {
			return null;
		}

		if ( str_contains( $rule, '/' ) ) {
			return $text . '/' . $parsed[1];
		}

		return $text;
	}

	/**
	 * Parses an address into packed bytes and its family.
	 *
	 * @param string $address Raw address.
	 *
	 * @return array{0: string, 1: int}|null Packed bytes and 4 or 6.
	 */
	private static function parseAddress( string $address ): ?array {
		$address = trim( $address );

		if ( '' === $address || strlen( $address ) > self::MAX_ADDRESS_LENGTH ) {
			return null;
		}

		$binary = inet_pton( $address );

		if ( false === $binary ) {
			return null;
		}

		if ( 16 === strlen( $binary ) ) {
			$mapped = self::mappedIpv4( $binary );

			if ( null !== $mapped ) {
				return array( $mapped, 4 );
			}

			return array( $binary, 6 );
		}

		return array( $binary, 4 );
	}

	/**
	 * Parses a rule into packed bytes, prefix length and family.
	 *
	 * @param string $rule Raw rule.
	 *
	 * @return array{0: string, 1: int, 2: int}|null Bytes, prefix and family.
	 */
	private static function parseRule( string $rule ): ?array {
		$rule = trim( $rule );

		if ( '' === $rule || strlen( $rule ) > self::MAX_RULE_LENGTH ) {
			return null;
		}

		if ( 1 === preg_match( '/\s/', $rule ) ) {
			return null;
		}

		$parts = explode( '/', $rule );

		if ( count( $parts ) > 2 ) {
			return null;
		}

		$address = self::parseAddress( $parts[0] );

		if ( null === $address ) {
			return null;
		}

		$max_prefix = 4 === $address[1] ? 32 : 128;
		$prefix     = $max_prefix;

		if ( 2 === count( $parts ) ) {
			if ( 1 !== preg_match( '/^(?:0|[1-9][0-9]{0,2})$/', $parts[1] ) ) {
				return null;
			}

			$prefix = (int) $parts[1];

			if ( $prefix > $max_prefix ) {
				return null;
			}
		}

		return array( $address[0], $prefix, $address[1] );
	}

	/**
	 * Extracts the IPv4 part of an IPv4-mapped IPv6 address.
	 *
	 * @param string $binary 16 packed bytes.
	 *
	 * @return string|null 4 packed bytes, or null when not mapped.
	 */
	private static function mappedIpv4( string $binary ): ?string {
		if ( str_repeat( "\0", 10 ) !== substr( $binary, 0, 10 ) || "\xff\xff" !== substr( $binary, 10, 2 ) ) {
			return null;
		}

		return substr( $binary, 12, 4 );
	}
}
