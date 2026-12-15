<?php
/**
 * Redirector unit tests.
 *
 * @package GeoBlock
 */

declare( strict_types = 1 );

namespace GeoBlock\Tests\Unit;

use GeoBlock\Http\Redirector;
use GeoBlock\Settings\Settings;
use PHPUnit\Framework\TestCase;

/**
 * Covers target validation and same-host target comparison.
 */
final class RedirectorTest extends TestCase {

	/**
	 * Resets options, filters and globals.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		geob_test_reset_options();
		Settings::flushCache();
		$GLOBALS['geob_test_filters']  = array();
		$GLOBALS['geob_test_home_url'] = 'http://example.test';
	}

	/**
	 * Restores globals.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		unset( $GLOBALS['geob_test_home_url'] );
		$GLOBALS['geob_test_filters'] = array();
	}

	/**
	 * A valid configured URL is returned and filtered.
	 *
	 * @return void
	 */
	public function test_target_accepts_valid_http_urls(): void {
		$this->setUrl( 'https://example.com/blocked' );

		$this->assertSame( 'https://example.com/blocked', Redirector::target() );

		$GLOBALS['geob_test_filters']['geob_redirect_url'][] = static fn (): string => 'http://other.test/out';

		$this->assertSame( 'http://other.test/out', Redirector::target() );
	}

	/**
	 * Empty, relative and dangerous schemes are rejected.
	 *
	 * @return void
	 */
	public function test_target_rejects_invalid_urls(): void {
		$invalid = array(
			'',
			'/blocked',
			'javascript:alert(1)',
			'data:text/html,hi',
			'ftp://example.com/file',
			'https:///missing-host',
		);

		foreach ( $invalid as $url ) {
			$this->setUrl( $url );
			$this->assertNull( Redirector::target(), $url );
		}

		$GLOBALS['geob_test_filters']['geob_redirect_url'][] = static fn (): array => array( 'bad' );
		$this->setUrl( 'https://example.com/blocked' );

		$this->assertNull( Redirector::target() );
	}

	/**
	 * Same host and path match regardless of query, case or trailing slash.
	 *
	 * @return void
	 */
	public function test_same_target_matches_host_and_path(): void {
		$this->assertTrue( Redirector::isSameTarget( 'http://example.test/blocked', '/blocked?x=1' ) );
		$this->assertTrue( Redirector::isSameTarget( 'http://EXAMPLE.TEST/blocked/', '/blocked' ) );
		$this->assertTrue( Redirector::isSameTarget( 'http://example.test/block%65d', '/blocked/' ) );
		$this->assertTrue( Redirector::isSameTarget( 'http://example.test/', '/' ) );
	}

	/**
	 * Different path, host, port or empty request URI do not match.
	 *
	 * @return void
	 */
	public function test_same_target_rejects_different_targets(): void {
		$this->assertFalse( Redirector::isSameTarget( 'http://example.test/blocked', '/' ) );
		$this->assertFalse( Redirector::isSameTarget( 'https://other.test/blocked', '/blocked' ) );
		$this->assertFalse( Redirector::isSameTarget( 'http://example.test:8080/blocked', '/blocked' ) );
		$this->assertFalse( Redirector::isSameTarget( 'http://example.test/blocked', '' ) );

		$GLOBALS['geob_test_home_url'] = 'http://example.test:8080';

		$this->assertTrue( Redirector::isSameTarget( 'http://example.test:8080/blocked', '/blocked' ) );
		$this->assertFalse( Redirector::isSameTarget( 'http://example.test/blocked', '/blocked' ) );
	}

	/**
	 * Stores the redirect URL setting and flushes the cache.
	 *
	 * @param string $url Redirect URL.
	 *
	 * @return void
	 */
	private function setUrl( string $url ): void {
		update_option( Settings::OPTION, array( 'redirect_url' => $url ) );
		Settings::flushCache();
	}
}
