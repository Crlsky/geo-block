<?php
/**
 * Log repository unit tests.
 *
 * @package GeoBlock
 */

declare( strict_types = 1 );

namespace GeoBlock\Tests\Unit;

use GeoBlock\Log\LogRepository;
use PHPUnit\Framework\TestCase;

/**
 * Covers log queries, grouping and retention cleanup.
 */
final class LogRepositoryTest extends TestCase {

	/**
	 * Fake wpdb.
	 *
	 * @var \GeobTestWpdb
	 */
	private \GeobTestWpdb $wpdb;

	/**
	 * Sets up a fake database.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->wpdb      = new \GeobTestWpdb();
		$GLOBALS['wpdb'] = $this->wpdb;
		$GLOBALS['geob_test_current_time'] = '2026-01-10 12:00:00';
	}

	/**
	 * Restores the database global.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		unset( $GLOBALS['wpdb'], $GLOBALS['geob_test_current_time'] );
	}

	/**
	 * Latest returns rows with limit and offset in the query.
	 *
	 * @return void
	 */
	public function test_latest_query(): void {
		$this->wpdb->results_return = array( array( 'id' => '1', 'ip' => '8.8.8.8' ) );

		$rows = LogRepository::latest( 10, 20 );

		$this->assertSame( $this->wpdb->results_return, $rows );
		$query = $this->wpdb->results_calls[0]['query'];
		$this->assertStringContainsString( 'FROM wp_geob_log', $query );
		$this->assertStringContainsString( 'ORDER BY created_at DESC, id DESC', $query );
		$this->assertStringContainsString( 'LIMIT 10 OFFSET 20', $query );
	}

	/**
	 * Count casts the scalar result to int.
	 *
	 * @return void
	 */
	public function test_count(): void {
		$this->wpdb->var_return = '42';

		$this->assertSame( 42, LogRepository::count() );
		$this->assertStringContainsString( 'SELECT COUNT(*) FROM wp_geob_log', $this->wpdb->queries[0] );
	}

	/**
	 * Count by country returns a code to total map.
	 *
	 * @return void
	 */
	public function test_count_by_country(): void {
		$this->wpdb->results_return = array(
			array(
				'country' => 'DE',
				'total'   => '3',
			),
			array(
				'country' => 'PL',
				'total'   => 2,
			),
		);

		$this->assertSame(
			array(
				'DE' => 3,
				'PL' => 2,
			),
			LogRepository::countByCountry()
		);
		$this->assertStringContainsString( 'GROUP BY country', $this->wpdb->results_calls[0]['query'] );
	}

	/**
	 * Retention deletes rows older than the UTC cutoff.
	 *
	 * @return void
	 */
	public function test_delete_older_than(): void {
		$this->wpdb->query_return = 5;

		$this->assertSame( 5, LogRepository::deleteOlderThan( 30 ) );
		$query = $this->wpdb->queries[0];
		$this->assertStringContainsString( 'DELETE FROM wp_geob_log WHERE created_at <', $query );
		$this->assertStringContainsString( '2025-12-11 12:00:00', $query );
	}

	/**
	 * Truncate empties the whole table.
	 *
	 * @return void
	 */
	public function test_truncate(): void {
		LogRepository::truncate();

		$this->assertSame( array( 'TRUNCATE TABLE wp_geob_log' ), $this->wpdb->queries );
	}
}
