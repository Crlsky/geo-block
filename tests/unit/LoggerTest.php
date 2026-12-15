<?php
/**
 * Logger unit tests.
 *
 * @package GeoBlock
 */

declare( strict_types = 1 );

namespace GeoBlock\Tests\Unit;

use GeoBlock\Http\Gatekeeper;
use GeoBlock\Log\Logger;
use GeoBlock\Settings\Settings;
use PHPUnit\Framework\TestCase;

/**
 * Covers opt-in logging, row construction, filter and truncation.
 */
final class LoggerTest extends TestCase {

	/**
	 * Original server superglobal.
	 *
	 * @var array<string, mixed>
	 */
	private array $original_server = array();

	/**
	 * Fake wpdb.
	 *
	 * @var \GeobTestWpdb
	 */
	private \GeobTestWpdb $wpdb;

	/**
	 * Resets state and globals.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->original_server = $_SERVER;

		geob_test_reset_options();
		Settings::flushCache();
		Gatekeeper::reset();
		$GLOBALS['geob_test_filters'] = array();
		$GLOBALS['geob_test_current_time'] = '2026-01-10 12:00:00';
		$this->resetContextGlobals();

		$this->wpdb         = new \GeobTestWpdb();
		$GLOBALS['wpdb']    = $this->wpdb;
		$_SERVER['REMOTE_ADDR'] = '8.8.8.8';
		$_SERVER['REQUEST_URI'] = '/secret?email=test@example.com';
		$_SERVER['HTTP_USER_AGENT'] = 'Test UA';
	}

	/**
	 * Restores globals.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		$_SERVER = $this->original_server;
		Gatekeeper::reset();
		Settings::flushCache();
		unset( $GLOBALS['geob_test_current_time'], $GLOBALS['wpdb'] );
		$GLOBALS['geob_test_filters'] = array();
		$this->resetContextGlobals();
	}

	/**
	 * A blocked request produces a complete row with the query stripped.
	 *
	 * @return void
	 */
	public function test_logs_blocked_request(): void {
		$this->setBlockedState( true );

		Logger::log( array() );

		$this->assertCount( 1, $this->wpdb->inserts );
		$insert = $this->wpdb->inserts[0];
		$this->assertSame( 'wp_geob_log', $insert['table'] );
		$this->assertSame( '2026-01-10 12:00:00', $insert['data']['created_at'] );
		$this->assertSame( '8.8.8.8', $insert['data']['ip'] );
		$this->assertSame( 'DE', $insert['data']['country'] );
		$this->assertSame( 'rest', $insert['data']['area'] );
		$this->assertSame( '/secret', $insert['data']['request_uri'] );
		$this->assertSame( 'Test UA', $insert['data']['user_agent'] );
		$this->assertSame( 'blocked', $insert['data']['reason'] );
		$this->assertSame( array( '%s', '%s', '%s', '%s', '%s', '%s', '%s' ), $insert['formats'] );
	}

	/**
	 * Logging disabled writes nothing.
	 *
	 * @return void
	 */
	public function test_logging_disabled_writes_nothing(): void {
		$this->setBlockedState( false );

		Logger::log( array() );

		$this->assertCount( 0, $this->wpdb->inserts );
	}

	/**
	 * Allowed requests are never logged.
	 *
	 * @return void
	 */
	public function test_allowed_request_is_not_logged(): void {
		$this->configure( array( 'countries' => array( 'PL' ), 'log_enabled' => true ) );
		$GLOBALS['geob_test_filters']['geob_resolved_country'][] = static fn (): string => 'PL';

		Gatekeeper::handleRest( 'original' );
		Logger::log( array() );

		$this->assertCount( 0, $this->wpdb->inserts );
	}

	/**
	 * URI and User-Agent are truncated to 255 characters.
	 *
	 * @return void
	 */
	public function test_uri_and_user_agent_are_truncated(): void {
		$_SERVER['REQUEST_URI']       = '/' . str_repeat( 'a', 300 ) . '?q=1';
		$_SERVER['HTTP_USER_AGENT']   = str_repeat( 'u', 400 );
		$this->setBlockedState( true );

		Logger::log( array() );

		$data = $this->wpdb->inserts[0]['data'];
		$this->assertSame( 255, strlen( $data['request_uri'] ) );
		$this->assertSame( 255, strlen( $data['user_agent'] ) );
	}

	/**
	 * The geob_log_entry filter can adjust known fields only.
	 *
	 * @return void
	 */
	public function test_filter_adjusts_known_fields(): void {
		$this->setBlockedState( true );

		$GLOBALS['geob_test_filters']['geob_log_entry'][] = static function ( array $row ): array {
			$row['reason']   = 'custom';
			$row['extra']    = 'ignored';
			$row['country']  = 'FR';

			return $row;
		};

		Logger::log( array() );

		$data = $this->wpdb->inserts[0]['data'];
		$this->assertSame( 'custom', $data['reason'] );
		$this->assertSame( 'FR', $data['country'] );
		$this->assertArrayNotHasKey( 'extra', $data );
	}

	/**
	 * Shortcut helpers set their fixed reasons.
	 *
	 * @return void
	 */
	public function test_reason_shortcuts(): void {
		$this->setBlockedState( true );

		Logger::logUnknownCountry();
		$this->assertSame( 'unknown_country', $this->wpdb->inserts[0]['data']['reason'] );

		Gatekeeper::reset();
		$this->setBlockedState( true );
		Logger::logMissingDb();
		$this->assertSame( 'db_missing', $this->wpdb->inserts[1]['data']['reason'] );
	}

	/**
	 * Configures settings and produces a blocked Gatekeeper state.
	 *
	 * @param bool $log_enabled Whether logging is enabled.
	 *
	 * @return void
	 */
	private function setBlockedState( bool $log_enabled ): void {
		$this->configure(
			array(
				'countries'    => array( 'PL' ),
				'log_enabled'  => $log_enabled,
				'redirect_url' => 'http://example.test/',
			)
		);

		$GLOBALS['geob_test_filters']['geob_resolved_country'][] = static fn (): string => 'DE';

		Gatekeeper::handleRest( 'original' );
	}

	/**
	 * Stores settings and flushes the cache.
	 *
	 * @param array<string, mixed> $settings Settings.
	 *
	 * @return void
	 */
	private function configure( array $settings ): void {
		update_option( Settings::OPTION, $settings );
		Settings::flushCache();
	}

	/**
	 * Clears request classification globals.
	 *
	 * @return void
	 */
	private function resetContextGlobals(): void {
		foreach ( array(
			'geob_test_is_admin',
			'geob_test_is_ajax',
			'geob_test_is_cron',
			'geob_test_is_feed',
			'geob_test_is_sitemap',
			'geob_test_is_woocommerce',
			'geob_test_is_cart',
			'geob_test_is_checkout',
			'geob_test_is_account_page',
		) as $key ) {
			$GLOBALS[ $key ] = false;
		}

		$GLOBALS['geob_test_sitemap'] = '';
	}
}
