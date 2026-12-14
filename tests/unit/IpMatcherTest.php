<?php
/**
 * IP matcher unit tests.
 *
 * @package GeoBlock
 */

declare( strict_types = 1 );

namespace GeoBlock\Tests\Unit;

use GeoBlock\Http\IpMatcher;
use PHPUnit\Framework\TestCase;

/**
 * Covers IPv4 and IPv6 matching, prefix boundaries and rule validation.
 */
final class IpMatcherTest extends TestCase {

	/**
	 * Matcher under test.
	 *
	 * @var IpMatcher
	 */
	private IpMatcher $matcher;

	/**
	 * Creates the matcher.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->matcher = new IpMatcher();
	}

	/**
	 * Basic IPv4 network membership.
	 *
	 * @return void
	 */
	public function test_ipv4_network(): void {
		$this->assertTrue( $this->matcher->matches( '192.168.1.5', '192.168.1.0/24' ) );
		$this->assertFalse( $this->matcher->matches( '192.168.2.5', '192.168.1.0/24' ) );
		$this->assertTrue( $this->matcher->matches( '192.168.1.5', '192.168.1.5' ) );
		$this->assertFalse( $this->matcher->matches( '192.168.1.6', '192.168.1.5' ) );
	}

	/**
	 * Prefix boundaries are respected byte by byte.
	 *
	 * @return void
	 */
	public function test_ipv4_prefix_boundaries(): void {
		$this->assertFalse( $this->matcher->matches( '10.0.0.10', '10.0.0.0/31' ) );
		$this->assertTrue( $this->matcher->matches( '10.0.0.1', '10.0.0.0/31' ) );
		$this->assertTrue( $this->matcher->matches( '10.0.3.255', '10.0.0.0/16' ) );
		$this->assertFalse( $this->matcher->matches( '10.1.0.0', '10.0.0.0/16' ) );
		$this->assertTrue( $this->matcher->matches( '10.0.0.10', '10.0.0.10/32' ) );
		$this->assertFalse( $this->matcher->matches( '10.0.0.11', '10.0.0.10/32' ) );
		$this->assertTrue( $this->matcher->matches( '192.168.1.129', '192.168.1.128/25' ) );
		$this->assertFalse( $this->matcher->matches( '192.168.1.127', '192.168.1.128/25' ) );
	}

	/**
	 * A zero prefix covers the whole family and nothing else.
	 *
	 * @return void
	 */
	public function test_zero_prefix_matches_whole_family(): void {
		$this->assertTrue( $this->matcher->matches( '1.2.3.4', '0.0.0.0/0' ) );
		$this->assertTrue( $this->matcher->matches( '255.255.255.255', '0.0.0.0/0' ) );
		$this->assertTrue( $this->matcher->matches( '2001:db8::1', '::/0' ) );
		$this->assertFalse( $this->matcher->matches( '1.2.3.4', '::/0' ) );
		$this->assertFalse( $this->matcher->matches( '2001:db8::1', '0.0.0.0/0' ) );
	}

	/**
	 * IPv6 matching handles case, compression and /128.
	 *
	 * @return void
	 */
	public function test_ipv6_matching(): void {
		$this->assertTrue( $this->matcher->matches( '2001:db8::1', '2001:db8::/32' ) );
		$this->assertFalse( $this->matcher->matches( '2001:db9::1', '2001:db8::/32' ) );
		$this->assertTrue( $this->matcher->matches( '2001:DB8::1', '2001:db8::/32' ) );
		$this->assertTrue( $this->matcher->matches( '2001:0db8:0000:0000:0000:0000:0000:0001', '2001:db8::1' ) );
		$this->assertTrue( $this->matcher->matches( '::1', '::1' ) );
		$this->assertFalse( $this->matcher->matches( '::2', '::1' ) );
		$this->assertTrue( $this->matcher->matches( '2001:db8::1', '2001:db8::1/128' ) );
		$this->assertTrue( $this->matcher->matches( '2001:db8::f', '2001:db8::8/125' ) );
		$this->assertFalse( $this->matcher->matches( '2001:db8::10', '2001:db8::8/125' ) );
		$this->assertFalse( $this->matcher->matches( '2001:db8::7', '2001:db8::8/125' ) );
	}

	/**
	 * IPv4-mapped IPv6 is treated as IPv4.
	 *
	 * @return void
	 */
	public function test_ipv4_mapped_address(): void {
		$this->assertTrue( $this->matcher->matches( '::ffff:192.0.2.1', '192.0.2.0/24' ) );
		$this->assertTrue( $this->matcher->matches( '::ffff:192.0.2.1', '192.0.2.1' ) );
		$this->assertFalse( $this->matcher->matches( '::ffff:192.0.3.1', '192.0.2.0/24' ) );
	}

	/**
	 * Invalid addresses and rules never match.
	 *
	 * @return void
	 */
	public function test_invalid_input_never_matches(): void {
		$this->assertFalse( $this->matcher->matches( 'not-an-ip', '0.0.0.0/0' ) );
		$this->assertFalse( $this->matcher->matches( '', '0.0.0.0/0' ) );
		$this->assertFalse( $this->matcher->matches( '999.1.1.1', '0.0.0.0/0' ) );
		$this->assertFalse( $this->matcher->matches( '2001:db8:::1', '::/0' ) );
	}

	/**
	 * Rule validation rejects malformed values.
	 *
	 * @return void
	 */
	public function test_rule_validation(): void {
		$invalid = array(
			'10.0.0.0/33',
			'2001:db8::/129',
			'abc',
			'1.2.3.4/',
			'1.2.3.4/24/8',
			'10.0.0.0/-1',
			'10.0.0.0/08',
			'10.0.0.0/abc',
			'1.2.3.4 /24',
			'',
			str_repeat( '1', 65 ),
		);

		foreach ( $invalid as $rule ) {
			$this->assertFalse( IpMatcher::isValidRule( $rule ), 'Rule should be invalid: ' . $rule );
			$this->assertFalse( $this->matcher->matches( '1.2.3.4', $rule ), 'Rule should not match: ' . $rule );
		}

		$this->assertTrue( IpMatcher::isValidRule( '10.0.0.0/8' ) );
		$this->assertTrue( IpMatcher::isValidRule( '1.2.3.4' ) );
		$this->assertTrue( IpMatcher::isValidRule( '1.2.3.4/32' ) );
		$this->assertTrue( IpMatcher::isValidRule( '::/0' ) );
		$this->assertTrue( IpMatcher::isValidRule( '2001:db8::/32' ) );
		$this->assertTrue( IpMatcher::isValidRule( '::ffff:192.0.2.1' ) );
	}

	/**
	 * Any match in the list is enough.
	 *
	 * @return void
	 */
	public function test_matches_any(): void {
		$this->assertTrue( $this->matcher->matchesAny( '10.1.2.3', array( '192.168.1.1', '10.0.0.0/8', 'abc' ) ) );
		$this->assertFalse( $this->matcher->matchesAny( '8.8.8.8', array( '192.168.1.1', '10.0.0.0/8' ) ) );
		$this->assertFalse( $this->matcher->matchesAny( '8.8.8.8', array() ) );
		$this->assertFalse( $this->matcher->matchesAny( '8.8.8.8', array( 42, null ) ) );
	}

	/**
	 * Normalisation produces canonical text.
	 *
	 * @return void
	 */
	public function test_normalize_address(): void {
		$this->assertSame( '8.8.8.8', IpMatcher::normalize( '::ffff:8.8.8.8' ) );
		$this->assertSame( '2001:db8::1', IpMatcher::normalize( '2001:0DB8:0000:0000:0000:0000:0000:0001' ) );
		$this->assertSame( '192.0.2.1', IpMatcher::normalize( ' 192.0.2.1 ' ) );
		$this->assertNull( IpMatcher::normalize( 'not-an-ip' ) );
		$this->assertNull( IpMatcher::normalize( '' ) );
		$this->assertNull( IpMatcher::normalize( '::ffff:999.0.0.1' ) );
	}

	/**
	 * Rule normalisation keeps the prefix form and canonicalises the address.
	 *
	 * @return void
	 */
	public function test_normalize_rule(): void {
		$this->assertSame( '10.0.0.0/8', IpMatcher::normalizeRule( ' 10.0.0.0/8 ' ) );
		$this->assertSame( '2001:db8::/32', IpMatcher::normalizeRule( '2001:DB8::/32' ) );
		$this->assertSame( '1.2.3.4', IpMatcher::normalizeRule( '::ffff:1.2.3.4' ) );
		$this->assertSame( '1.2.3.4/32', IpMatcher::normalizeRule( '1.2.3.4/32' ) );
		$this->assertNull( IpMatcher::normalizeRule( '10.0.0.0/33' ) );
	}
}
