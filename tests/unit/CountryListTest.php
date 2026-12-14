<?php
/**
 * Country list unit tests.
 *
 * @package GeoBlock
 */

declare( strict_types = 1 );

namespace GeoBlock\Tests\Unit;

use GeoBlock\Geo\CountryList;
use PHPUnit\Framework\TestCase;

/**
 * Covers completeness and lookups of the built in ISO2 list.
 */
final class CountryListTest extends TestCase {

	/**
	 * Every ISO2 code is present exactly once and carries a name.
	 *
	 * @return void
	 */
	public function test_list_is_complete(): void {
		$all = CountryList::all();

		$this->assertCount( 249, $all );
		$this->assertSame( array_keys( $all ), array_values( array_unique( array_keys( $all ) ) ) );

		foreach ( $all as $code => $name ) {
			$this->assertMatchesRegularExpression( '/^[A-Z]{2}$/', $code );
			$this->assertNotSame( '', trim( $name ) );
		}
	}

	/**
	 * Codes are exposed as a plain list.
	 *
	 * @return void
	 */
	public function test_codes_are_listed(): void {
		$codes = CountryList::codes();

		$this->assertContains( 'PL', $codes );
		$this->assertContains( 'ZW', $codes );
		$this->assertSame( range( 0, count( $codes ) - 1 ), array_keys( $codes ) );
	}

	/**
	 * Lookups accept any case and fall back to the code itself.
	 *
	 * @return void
	 */
	public function test_lookup(): void {
		$this->assertSame( 'Polska', CountryList::name( 'PL' ) );
		$this->assertSame( 'Polska', CountryList::name( 'pl' ) );
		$this->assertTrue( CountryList::exists( 'DE' ) );
		$this->assertFalse( CountryList::exists( 'XX' ) );
		$this->assertSame( 'XX', CountryList::name( 'XX' ) );
	}
}
