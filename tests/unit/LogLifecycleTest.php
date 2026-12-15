<?php
/**
 * Log installer and cleanup unit tests.
 *
 * @package GeoBlock
 */

declare( strict_types = 1 );

namespace GeoBlock\Tests\Unit;

use GeoBlock\Log\Cleanup;
use GeoBlock\Log\LogInstaller;
use GeoBlock\Settings\Settings;
use PHPUnit\Framework\TestCase;

/**
 * Covers schema installation, upgrade check, cron and retention run.
 */
final class LogLifecycleTest extends TestCase {

	/**
	 * Fake wpdb.
	 *
	 * @var \GeobTestWpdb
	 */
	private \GeobTestWpdb $wpdb;

	/**
	 * Resets options and globals.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		geob_test_reset_options();
		Settings::flushCache();
		$this->wpdb                         = new \GeobTestWpdb();
		$GLOBALS['wpdb']                    = $this->wpdb;
		$GLOBALS['geob_test_dbdelta']       = array();
		$GLOBALS['geob_test_scheduled']     = array();
		$GLOBALS['geob_test_cleared_schedule'] = array();
		$GLOBALS['geob_test_current_time']  = '2026-01-10 12:00:00';
	}

	/**
	 * Restores globals.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		unset(
			$GLOBALS['wpdb'],
			$GLOBALS['geob_test_dbdelta'],
			$GLOBALS['geob_test_scheduled'],
			$GLOBALS['geob_test_cleared_schedule'],
			$GLOBALS['geob_test_current_time']
		);
	}

	/**
	 * Table name uses the WordPress prefix.
	 *
	 * @return void
	 */
	public function test_table_name(): void {
		$this->assertSame( 'wp_geob_log', LogInstaller::tableName() );
	}

	/**
	 * Install creates the table schema and stores the version.
	 *
	 * @return void
	 */
	public function test_install_creates_schema(): void {
		LogInstaller::install();

		$this->assertSame( LogInstaller::SCHEMA_VERSION, get_option( LogInstaller::OPTION ) );
		$this->assertCount( 1, $GLOBALS['geob_test_dbdelta'] );
		$sql = $GLOBALS['geob_test_dbdelta'][0];

		foreach ( array( 'CREATE TABLE wp_geob_log', 'id bigint(20) unsigned', 'created_at datetime', 'ip varchar(45)', 'country char(2)', 'area varchar(20)', 'request_uri varchar(255)', 'user_agent varchar(255)', 'reason varchar(32)', 'PRIMARY KEY  (id)', 'KEY created_at (created_at)', 'KEY country (country)', 'ENGINE=InnoDB' ) as $needle ) {
			$this->assertStringContainsString( $needle, $sql );
		}
	}

	/**
	 * maybeUpgrade only installs when the stored version is behind.
	 *
	 * @return void
	 */
	public function test_maybe_upgrade(): void {
		LogInstaller::maybeUpgrade();
		$this->assertCount( 1, $GLOBALS['geob_test_dbdelta'] );

		$GLOBALS['geob_test_dbdelta'] = array();
		update_option( LogInstaller::OPTION, LogInstaller::SCHEMA_VERSION );
		LogInstaller::maybeUpgrade();

		$this->assertSame( array(), $GLOBALS['geob_test_dbdelta'] );
	}

	/**
	 * Schedule and unschedule manage the daily cleanup event.
	 *
	 * @return void
	 */
	public function test_schedule_and_unschedule(): void {
		Cleanup::schedule();
		Cleanup::unschedule();

		$event = $GLOBALS['geob_test_scheduled'][0];
		$this->assertSame( 'daily', $event['recurrence'] );
		$this->assertSame( 'geob_daily_cleanup', $event['hook'] );
		$this->assertGreaterThan( time(), $event['timestamp'] );
		$this->assertSame( array( 'geob_daily_cleanup' ), $GLOBALS['geob_test_cleared_schedule'] );
	}

	/**
	 * Cleanup run applies retention even when logging is disabled.
	 *
	 * @return void
	 */
	public function test_run_cleans_using_retention(): void {
		update_option(
			Settings::OPTION,
			array(
				'log_enabled'        => false,
				'log_retention_days' => 7,
			)
		);
		Settings::flushCache();

		Cleanup::run();

		$this->assertCount( 1, $this->wpdb->queries );
		$this->assertStringContainsString( '2026-01-03 12:00:00', $this->wpdb->queries[0] );
	}
}
