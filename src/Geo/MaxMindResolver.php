<?php
/**
 * MaxMind GeoLite2 country resolver.
 *
 * @package GeoBlock
 */

declare( strict_types = 1 );

namespace GeoBlock\Geo;

use GeoBlock\Http\IpMatcher;
use GeoIp2\Database\Reader;
use GeoIp2\Exception\AddressNotFoundException;

defined( 'ABSPATH' ) || exit;

/**
 * Resolves the visitor country from the local GeoLite2 database.
 *
 * The reader is created lazily and reused for the whole request. Missing
 * vendor code, a missing database or a corrupt file never raise a fatal:
 * resolve() returns null and lastError() explains why (D3, D4).
 */
final class MaxMindResolver implements CountryResolverInterface {

	/**
	 * Maximum number of memoised addresses per resolver instance.
	 */
	private const CACHE_LIMIT = 32;

	/**
	 * Shared reader for the current request.
	 *
	 * @var Reader|null
	 */
	private static ?Reader $reader = null;

	/**
	 * Canonical path the shared reader was opened from.
	 *
	 * @var string|null
	 */
	private static ?string $reader_path = null;

	/**
	 * Canonical path whose reader construction failed, to avoid retrying it.
	 *
	 * @var string|null
	 */
	private static ?string $failed_path = null;

	/**
	 * Reason the last resolution failed.
	 *
	 * @var string|null
	 */
	private ?string $last_error = null;

	/**
	 * Per instance lookup cache keyed by normalised IP.
	 *
	 * @var array<string, array{country: string|null, error: string|null}>
	 */
	private array $cache = array();

	/**
	 * Resolves the country for an IP address.
	 *
	 * @param string $ip Client IP address.
	 *
	 * @return string|null Uppercase ISO2 code, or null when unknown.
	 */
	public function resolve( string $ip ): ?string {
		$normalized = IpMatcher::normalize( $ip );

		if ( null === $normalized ) {
			$this->last_error = 'invalid_ip';

			return null;
		}

		if ( array_key_exists( $normalized, $this->cache ) ) {
			$this->last_error = $this->cache[ $normalized ]['error'];

			return $this->cache[ $normalized ]['country'];
		}

		$country = $this->lookup( $normalized );

		/**
		 * Filters the country resolved for an IP address.
		 *
		 * Runs even when the lookup failed (including private addresses), so
		 * an integration or end to end test can supply a country without a
		 * database file.
		 *
		 * @param string|null $country ISO2 code, or null when unknown.
		 * @param string      $ip      Normalised IP address.
		 */
		$filtered = apply_filters( 'geob_resolved_country', $country, $normalized );

		if ( null === $filtered ) {
			$country = null;
		} elseif ( is_string( $filtered ) ) {
			$code = strtoupper( trim( $filtered ) );

			if ( 1 === preg_match( '/^[A-Z]{2}$/', $code ) ) {
				$country          = $code;
				$this->last_error = null;
			}
		}

		$this->remember( $normalized, $country, $this->last_error );

		return $country;
	}

	/**
	 * Returns the reason the last lookup failed.
	 *
	 * @return string|null
	 */
	public function lastError(): ?string {
		return $this->last_error;
	}

	/**
	 * Performs the actual lookup without applying the filter.
	 *
	 * @param string $ip Normalised IP address.
	 *
	 * @return string|null
	 */
	private function lookup( string $ip ): ?string {
		$this->last_error = null;

		if ( ClientIp::isPrivate( $ip ) ) {
			$this->last_error = 'private_ip';

			return null;
		}

		if ( ! class_exists( Reader::class ) ) {
			$this->last_error = 'vendor_missing';

			return null;
		}

		$path = DatabaseLocator::resolve();

		if ( null === $path || ! DatabaseLocator::isAllowedPath( $path ) || ! is_readable( $path ) ) {
			$this->last_error = 'db_missing';

			return null;
		}

		$real = realpath( $path );

		if ( false === $real ) {
			$this->last_error = 'db_missing';

			return null;
		}

		if ( self::$failed_path === $real ) {
			$this->last_error = 'db_corrupt';

			return null;
		}

		$reader = $this->reader( $real );

		if ( null === $reader ) {
			$this->last_error = 'db_corrupt';

			return null;
		}

		try {
			$record = $reader->country( $ip );
			$code   = $record->country->isoCode;
		} catch ( AddressNotFoundException $exception ) {
			$this->last_error = 'not_found';

			return null;
		} catch ( \InvalidArgumentException $exception ) {
			$this->last_error = 'not_found';

			return null;
		} catch ( \Throwable $exception ) {
			$this->failReader( $real );
			$this->last_error = 'db_corrupt';

			return null;
		}

		$country = is_string( $code ) ? strtoupper( trim( $code ) ) : '';

		if ( 1 !== preg_match( '/^[A-Z]{2}$/', $country ) ) {
			$this->last_error = 'not_found';

			return null;
		}

		return $country;
	}

	/**
	 * Opens the MaxMind reader once per canonical database path.
	 *
	 * @param string $real_path Canonical database path.
	 *
	 * @return Reader|null Null when the database cannot be opened.
	 */
	private function reader( string $real_path ): ?Reader {
		if ( null !== self::$reader && self::$reader_path === $real_path ) {
			return self::$reader;
		}

		if ( null !== self::$reader ) {
			self::$reader->close();
			self::$reader      = null;
			self::$reader_path = null;
		}

		try {
			$reader = new Reader( $real_path );
		} catch ( \Throwable $exception ) {
			self::$failed_path = $real_path;

			return null;
		}

		self::$reader      = $reader;
		self::$reader_path = $real_path;
		self::$failed_path = null;

		return $reader;
	}

	/**
	 * Closes and forgets a reader that failed during a lookup.
	 *
	 * @param string $real_path Canonical database path.
	 *
	 * @return void
	 */
	private function failReader( string $real_path ): void {
		if ( null !== self::$reader ) {
			self::$reader->close();
		}

		self::$reader      = null;
		self::$reader_path = null;
		self::$failed_path = $real_path;
	}

	/**
	 * Stores a lookup result in the per instance cache.
	 *
	 * @param string      $ip      Normalised IP address.
	 * @param string|null $country Resolved country.
	 * @param string|null $error   Failure reason.
	 *
	 * @return void
	 */
	private function remember( string $ip, ?string $country, ?string $error ): void {
		if ( count( $this->cache ) >= self::CACHE_LIMIT && ! array_key_exists( $ip, $this->cache ) ) {
			array_shift( $this->cache );
		}

		$this->cache[ $ip ] = array(
			'country' => $country,
			'error'   => $error,
		);
	}
}
