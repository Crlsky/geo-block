<?php
/**
 * Contract for resolving a visitor country from an IP address.
 *
 * @package GeoBlock
 */

declare( strict_types = 1 );

namespace GeoBlock\Geo;

defined( 'ABSPATH' ) || exit;

/**
 * Country resolution source used by the request gatekeeper.
 *
 * The default implementation reads the local GeoLite2 database, while the
 * interface keeps the door open for another source in the future (D3).
 */
interface CountryResolverInterface {

	/**
	 * Resolves the ISO 3166-1 alpha-2 country code for an IP address.
	 *
	 * @param string $ip Client IP address.
	 *
	 * @return string|null Uppercase ISO2 code, or null when unknown.
	 */
	public function resolve( string $ip ): ?string;

	/**
	 * Returns the reason why the last resolve() call returned null.
	 *
	 * Known values: vendor_missing, db_missing, db_corrupt, not_found,
	 * private_ip and invalid_ip.
	 *
	 * @return string|null Null after a successful lookup or when there is no error.
	 */
	public function lastError(): ?string;
}
