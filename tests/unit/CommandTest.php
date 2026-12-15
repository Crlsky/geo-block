<?php
/**
 * WP-CLI command unit tests.
 *
 * @package GeoBlock
 */

declare( strict_types = 1 );

namespace GeoBlock\Tests\Unit;

use GeoBlock\Cli\Command;
use GeoBlock\Http\Gatekeeper;
use GeoBlock\Settings\Settings;
use PHPUnit\Framework\TestCase;

/**
 * Covers status, lookup, db-check, clear-log and bypass commands.
 */
final class CommandTest extends TestCase {

	/**
	 * Temporary root directory.
	 *
	 * @var string
	 */
	private string $root = '';

	/**
	 * Temporary uploads directory.
	 *
	 * @var string
	 */
	private string $uploads = '';

	/**
	 * Fake wpdb.
	 *
	 * @var \GeobTestWpdb
	 */
	private \GeobTestWpdb $wpdb;

	/**
	 * Resets options, globals and CLI capture arrays.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		geob_test_reset_options();
		Settings::flushCache();
		Gatekeeper::reset();
		$GLOBALS['geob_test_filters'] = array();
		$GLOBALS['geob_test_can']     = array( 'manage_options' => true );
		$this->resetCliGlobals();

		$this->root    = sys_get_temp_dir() . '/geob-cli-' . bin2hex( random_bytes( 6 ) );
		$this->uploads = $this->root . '/uploads';
		mkdir( $this->uploads . '/geo-block', 0777, true );

		$GLOBALS['geob_test_upload_dir'] = array(
			'basedir' => $this->uploads,
			'baseurl' => 'http://example.test/uploads',
		);

		$this->wpdb                 = new \GeobTestWpdb();
		$GLOBALS['wpdb']            = $this->wpdb;
		$GLOBALS['geob_test_current_time'] = '2026-01-10 12:00:00';
	}

	/**
	 * Cleans temporary files and globals.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		unset(
			$GLOBALS['geob_test_upload_dir'],
			$GLOBALS['wpdb'],
			$GLOBALS['geob_test_current_time'],
			$GLOBALS['geob_test_can']
		);
		$GLOBALS['geob_test_filters'] = array();
		Gatekeeper::reset();
		$this->removeDir( $this->root );
	}

	/**
	 * Status reports configuration, database facts and log count.
	 *
	 * @return void
	 */
	public function test_status_prints_rows(): void {
		update_option(
			Settings::OPTION,
			array(
				'enabled'    => false,
				'mode'       => 'block',
				'countries'  => array( 'PL', 'DE' ),
				'fail_mode'  => 'closed',
				'bypass'     => array( 'search_bots' => false ),
			)
		);
		Settings::flushCache();
		$this->wpdb->var_return = 7;

		( new Command() )->status();

		$this->assertCount( 1, $GLOBALS['geob_test_cli_format'] );
		$call = $GLOBALS['geob_test_cli_format'][0];
		$this->assertSame( 'table', $call['format'] );
		$this->assertSame( array( 'label', 'value' ), $call['fields'] );

		$values = array();

		foreach ( $call['items'] as $row ) {
			$values[ $row['label'] ] = (string) $row['value'];
		}

		$this->assertSame( 'no', $values['Enabled'] );
		$this->assertSame( 'block', $values['Mode'] );
		$this->assertSame( '2', $values['Countries'] );
		$this->assertSame( 'closed', $values['Fail mode'] );
		$this->assertSame( 'disabled', $values['Search bot bypass'] );
		$this->assertSame( 'n/a', $values['Database age (days)'] );
		$this->assertSame( 'no', $values['Database fresh'] );
		$this->assertSame( 'present', $values['Vendor'] );
		$this->assertSame( '7', $values['Log entries'] );
	}

	/**
	 * Lookup prints success, private IP warning and validation errors.
	 *
	 * @return void
	 */
	public function test_lookup(): void {
		$GLOBALS['geob_test_filters']['geob_resolved_country'][] = static fn (): string => 'DE';

		( new Command() )->lookup( array( '8.8.8.8' ) );
		$this->assertStringContainsString( '8.8.8.8: DE', $GLOBALS['geob_test_cli_success'][0] );

		( new Command() )->lookup( array( '192.168.1.1' ) );
		$this->assertStringContainsString( 'private or reserved', $GLOBALS['geob_test_cli_warnings'][0] );

		( new Command() )->lookup( array( 'not-an-ip' ) );
		$this->assertStringContainsString( 'valid IP address', $GLOBALS['geob_test_cli_errors'][0] );
	}

	/**
	 * db-check fails on a missing file and passes with a valid fixture.
	 *
	 * @return void
	 */
	public function test_db_check(): void {
		( new Command() )->db_check();
		$this->assertStringContainsString( 'missing', $GLOBALS['geob_test_cli_errors'][0] );

		$this->resetCliGlobals();
		$source = GEOB_DIR . 'db/GeoLite2-Country.mmdb';

		if ( is_file( $source ) ) {
			$target = $this->uploads . '/geo-block/GeoLite2-Country.mmdb';
			copy( $source, $target );
			Settings::flushCache();

			( new Command() )->db_check();
			$this->assertSame( array(), $GLOBALS['geob_test_cli_errors'] );
			$this->assertSame( 'Database check passed.', $GLOBALS['geob_test_cli_success'][0] );
			$this->assertStringContainsString( '8.8.8.8: US', implode( "\n", $GLOBALS['geob_test_cli_lines'] ) );
		}
	}

	/**
	 * Clear-log confirms, truncates or deletes by age.
	 *
	 * @return void
	 */
	public function test_clear_log(): void {
		$command = new Command();

		$command->clear_log( array(), array( 'yes' => true ) );
		$this->assertCount( 1, $GLOBALS['geob_test_cli_confirm'] );
		$this->assertStringContainsString( 'TRUNCATE TABLE wp_geob_log', $this->wpdb->queries[0] );

		$this->resetCliGlobals();
		$this->wpdb->queries     = array();
		$this->wpdb->query_return = 3;

		$command->clear_log( array(), array( 'older-than' => '7', 'yes' => true ) );
		$this->assertCount( 1, $this->wpdb->queries );
		$this->assertStringContainsString( 'DELETE FROM wp_geob_log WHERE created_at <', $this->wpdb->queries[0] );
		$this->assertStringContainsString( 'Deleted 3 log entries.', $GLOBALS['geob_test_cli_success'][0] );
	}

	/**
	 * Bypass reports trusted IPs and rejects invalid input.
	 *
	 * @return void
	 */
	public function test_bypass(): void {
		update_option( Settings::OPTION, array( 'bypass' => array( 'trusted_ips' => array( '8.8.8.0/24' ) ) ) );
		Settings::flushCache();

		$command = new Command();
		$command->bypass( array( '8.8.8.8' ) );
		$command->bypass( array( '1.1.1.1' ) );
		$command->bypass( array( 'invalid' ) );

		$this->assertStringContainsString( '8.8.8.8: bypass', $GLOBALS['geob_test_cli_lines'][0] );
		$this->assertStringContainsString( '1.1.1.1: not bypassed', $GLOBALS['geob_test_cli_lines'][1] );
		$this->assertStringContainsString( 'valid IP address', $GLOBALS['geob_test_cli_errors'][0] );
	}

	/**
	 * Clears CLI capture globals.
	 *
	 * @return void
	 */
	private function resetCliGlobals(): void {
		$GLOBALS['geob_test_cli_format']   = array();
		$GLOBALS['geob_test_cli_commands'] = array();
		$GLOBALS['geob_test_cli_lines']    = array();
		$GLOBALS['geob_test_cli_success']  = array();
		$GLOBALS['geob_test_cli_warnings'] = array();
		$GLOBALS['geob_test_cli_errors']   = array();
		$GLOBALS['geob_test_cli_confirm']  = array();
	}

	/**
	 * Removes a file or directory tree.
	 *
	 * @param string $path Path to remove.
	 *
	 * @return void
	 */
	private function removeDir( string $path ): void {
		if ( is_link( $path ) || is_file( $path ) ) {
			unlink( $path );

			return;
		}

		if ( ! is_dir( $path ) ) {
			return;
		}

		foreach ( (array) scandir( $path ) as $entry ) {
			if ( '.' === $entry || '..' === $entry ) {
				continue;
			}

			$this->removeDir( $path . '/' . $entry );
		}

		rmdir( $path );
	}
}
