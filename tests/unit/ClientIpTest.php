<?php
/**
 * Client IP unit tests.
 *
 * @package GeoBlock
 */

declare( strict_types = 1 );

namespace GeoBlock\Tests\Unit;

use GeoBlock\Geo\ClientIp;
use PHPUnit\Framework\TestCase;

/**
 * Covers REMOTE_ADDR handling, the filter and private range detection.
 */
final class ClientIpTest extends TestCase {

	/**
	 * Original REMOTE_ADDR value.
	 *
	 * @var string|null
	 */
	private ?string $original = null;

	/**
	 * Preserves the server superglobal and clears filters.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->original = isset( $_SERVER['REMOTE_ADDR'] ) && is_string( $_SERVER['REMOTE_ADDR'] )
			? $_SERVER['REMOTE_ADDR']
			: null;

		$GLOBALS['geob_test_filters'] = array();
	}

	/**
	 * Restores the server superglobal and cleared filters.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		if ( null === $this->original ) {
			unset( $_SERVER['REMOTE_ADDR'] );
		} else {
			$_SERVER['REMOTE_ADDR'] = $this->original;
		}

		unset( $_SERVER['HTTP_X_FORWARDED_FOR'] );

		$GLOBALS['geob_test_filters'] = array();
	}

	/**
	 * The address comes from REMOTE_ADDR.
	 *
	 * @return void
	 */
	public function test_reads_remote_addr(): void {
		$_SERVER['REMOTE_ADDR'] = '8.8.8.8';

		$this->assertSame( '8.8.8.8', ClientIp::get() );
	}

	/**
	 * Missing or malformed REMOTE_ADDR yields null.
	 *
	 * @return void
	 */
	public function test_missing_or_invalid_returns_null(): void {
		unset( $_SERVER['REMOTE_ADDR'] );
		$this->assertNull( ClientIp::get() );

		$_SERVER['REMOTE_ADDR'] = 'not-an-ip';
		$this->assertNull( ClientIp::get() );

		$_SERVER['REMOTE_ADDR'] = '';
		$this->assertNull( ClientIp::get() );
	}

	/**
	 * An IPv4-mapped IPv6 address is normalised to IPv4.
	 *
	 * @return void
	 */
	public function test_mapped_address_is_normalised(): void {
		$_SERVER['REMOTE_ADDR'] = '::ffff:8.8.8.8';

		$this->assertSame( '8.8.8.8', ClientIp::get() );
	}

	/**
	 * Forwarding headers are not consulted by default.
	 *
	 * @return void
	 */
	public function test_forwarding_headers_are_ignored(): void {
		$_SERVER['REMOTE_ADDR']          = '8.8.8.8';
		$_SERVER['HTTP_X_FORWARDED_FOR'] = '1.2.3.4';

		$this->assertSame( '8.8.8.8', ClientIp::get() );
	}

	/**
	 * The filter can replace the address and its result is re-validated.
	 *
	 * @return void
	 */
	public function test_filter_override_is_revalidated(): void {
		$_SERVER['REMOTE_ADDR'] = '8.8.8.8';

		add_filter(
			'geob_client_ip',
			static function (): string {
				return '203.0.113.7';
			}
		);

		$this->assertSame( '203.0.113.7', ClientIp::get() );

		$GLOBALS['geob_test_filters'] = array();

		add_filter(
			'geob_client_ip',
			static function (): string {
				return 'garbage';
			}
		);

		$this->assertNull( ClientIp::get() );
	}

	/**
	 * Private, loopback, link-local and reserved ranges are detected.
	 *
	 * @return void
	 */
	public function test_private_addresses(): void {
		$private = array( '10.0.0.1', '172.16.5.4', '192.168.1.1', '127.0.0.1', '169.254.1.1', '::1', 'fd00::1', 'fe80::1' );

		foreach ( $private as $ip ) {
			$this->assertTrue( ClientIp::isPrivate( $ip ), 'Should be private: ' . $ip );
		}

		$public = array( '8.8.8.8', '1.1.1.1', '2001:4860:4860::8888', 'not-an-ip', '' );

		foreach ( $public as $ip ) {
			$this->assertFalse( ClientIp::isPrivate( $ip ), 'Should not be private: ' . $ip );
		}
	}
}
