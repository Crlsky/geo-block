<?php
/**
 * Bypass checker unit tests.
 *
 * @package GeoBlock
 */

declare( strict_types = 1 );

namespace GeoBlock\Tests\Unit;

use GeoBlock\Http\BypassChecker;
use GeoBlock\Settings\Settings;
use PHPUnit\Framework\TestCase;

/**
 * Covers filter, bot, logged-in and trusted IP bypass rules.
 */
final class BypassCheckerTest extends TestCase {

	/**
	 * Clears options, filters and globals.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		geob_test_reset_options();
		Settings::flushCache();
		$GLOBALS['geob_test_filters'] = array();
		$GLOBALS['geob_test_can']     = array();
		$GLOBALS['geob_test_logged_in'] = false;
		unset( $_SERVER['HTTP_USER_AGENT'] );
	}

	/**
	 * Restores globals after each test.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		unset( $_SERVER['HTTP_USER_AGENT'], $GLOBALS['geob_test_can'] );
		$GLOBALS['geob_test_logged_in'] = false;
		$GLOBALS['geob_test_filters']   = array();
	}

	/**
	 * The geob_bypass filter can force a bypass before any other rule.
	 *
	 * @return void
	 */
	public function test_filter_can_force_bypass(): void {
		update_option(
			Settings::OPTION,
			array(
				'bypass' => array(
					'search_bots' => false,
					'logged_in'   => false,
				),
			)
		);
		Settings::flushCache();

		$received = array();

		$GLOBALS['geob_test_filters']['geob_bypass'][] = static function ( bool $bypass, string $ip, string $area ) use ( &$received ): bool {
			$received = array( $bypass, $ip, $area );

			return true;
		};

		$this->assertTrue( BypassChecker::shouldBypass( '8.8.8.8', 'frontend' ) );
		$this->assertSame( array( false, '8.8.8.8', 'frontend' ), $received );
	}

	/**
	 * A false filter result falls through to the other checks.
	 *
	 * @return void
	 */
	public function test_filter_false_falls_through(): void {
		$GLOBALS['geob_test_filters']['geob_bypass'][] = static fn (): bool => false;

		$this->assertFalse(
			BypassChecker::shouldBypass(
				'8.8.8.8',
				'frontend',
				array(
					'user_agent' => 'Mozilla/5.0',
					'logged_in'  => false,
				)
			)
		);
	}

	/**
	 * Known search engine bots bypass by User-Agent substring.
	 *
	 * @return void
	 */
	public function test_search_bot_bypass(): void {
		$agents = array(
			'Googlebot/2.1',
			'Mozilla/5.0 (compatible; bingbot/2.0)',
			'DuckDuckBot/1.0',
			'YandexBot/3.0',
			'Applebot/0.1',
			'Baiduspider/2.0',
		);

		foreach ( $agents as $agent ) {
			$this->assertTrue(
				BypassChecker::shouldBypass(
					'8.8.8.8',
					'frontend',
					array(
						'user_agent' => $agent,
						'logged_in'  => false,
					)
				),
				$agent
			);
		}

		$this->assertFalse(
			BypassChecker::shouldBypass(
				'8.8.8.8',
				'frontend',
				array(
					'user_agent' => 'Mozilla/5.0 Chrome/120',
					'logged_in'  => false,
				)
			)
		);
	}

	/**
	 * Disabling the bot bypass makes a spoofed bot UA blockable.
	 *
	 * @return void
	 */
	public function test_search_bot_bypass_can_be_disabled(): void {
		update_option( Settings::OPTION, array( 'bypass' => array( 'search_bots' => false ) ) );
		Settings::flushCache();

		$this->assertFalse(
			BypassChecker::shouldBypass(
				'8.8.8.8',
				'frontend',
				array(
					'user_agent' => 'Googlebot/2.1',
					'logged_in'  => false,
				)
			)
		);
	}

	/**
	 * The User-Agent header is read from the server when not injected.
	 *
	 * @return void
	 */
	public function test_user_agent_comes_from_server(): void {
		$_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 (compatible; Googlebot/2.1)';

		$this->assertTrue(
			BypassChecker::shouldBypass( '8.8.8.8', 'frontend', array( 'logged_in' => false ) )
		);
	}

	/**
	 * Logged in users bypass only with the required capability and toggle.
	 *
	 * @return void
	 */
	public function test_logged_in_bypass(): void {
		$this->assertTrue(
			BypassChecker::shouldBypass(
				'8.8.8.8',
				'frontend',
				array(
					'user_agent' => 'Mozilla/5.0',
					'logged_in'  => true,
					'can_bypass' => true,
				)
			)
		);

		$this->assertFalse(
			BypassChecker::shouldBypass(
				'8.8.8.8',
				'frontend',
				array(
					'user_agent' => 'Mozilla/5.0',
					'logged_in'  => true,
					'can_bypass' => false,
				)
			)
		);

		update_option( Settings::OPTION, array( 'bypass' => array( 'logged_in' => false ) ) );
		Settings::flushCache();

		$this->assertFalse(
			BypassChecker::shouldBypass(
				'8.8.8.8',
				'frontend',
				array(
					'user_agent' => 'Mozilla/5.0',
					'logged_in'  => true,
					'can_bypass' => true,
				)
			)
		);
	}

	/**
	 * Trusted IPs and CIDR blocks bypass without any lookup.
	 *
	 * @return void
	 */
	public function test_trusted_ip_bypass(): void {
		update_option(
			Settings::OPTION,
			array(
				'bypass' => array(
					'trusted_ips' => array( '203.0.113.10', '198.51.100.0/24', '2001:db8::/32' ),
				),
			)
		);
		Settings::flushCache();

		$context = array(
			'user_agent' => 'Mozilla/5.0',
			'logged_in'  => false,
		);

		$this->assertTrue( BypassChecker::shouldBypass( '203.0.113.10', 'frontend', $context ) );
		$this->assertTrue( BypassChecker::shouldBypass( '198.51.100.7', 'frontend', $context ) );
		$this->assertTrue( BypassChecker::shouldBypass( '2001:db8::5', 'frontend', $context ) );
		$this->assertFalse( BypassChecker::shouldBypass( '8.8.8.8', 'frontend', $context ) );
	}
}
