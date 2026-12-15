<?php
/**
 * Block log queries.
 *
 * @package GeoBlock
 */

declare( strict_types = 1 );

namespace GeoBlock\Log;

defined( 'ABSPATH' ) || exit;

/**
 * Read-only queries and retention cleanup for the block log table.
 */
final class LogRepository {

	/**
	 * Returns the latest log entries, newest first.
	 *
	 * @param int $limit  Maximum rows.
	 * @param int $offset Row offset.
	 *
	 * @return array<int, array<string, string>>
	 */
	public static function latest( int $limit = 50, int $offset = 0 ): array {
		global $wpdb;

		$table = LogInstaller::tableName();
		$sql   = "SELECT id, created_at, ip, country, area, request_uri, user_agent, reason FROM {$table} ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d";

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin log table; direct query is intentional and values are prepared.
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, max( 0, $limit ), max( 0, $offset ) ), ARRAY_A );

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Returns the total number of log entries.
	 *
	 * @return int
	 */
	public static function count(): int {
		global $wpdb;

		$table = LogInstaller::tableName();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin log table; static count query with internal table name.
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
	}

	/**
	 * Returns entry counts grouped by country code.
	 *
	 * @return array<string, int>
	 */
	public static function countByCountry(): array {
		global $wpdb;

		$table = LogInstaller::tableName();
		$sql   = "SELECT country, COUNT(*) AS total FROM {$table} GROUP BY country ORDER BY total DESC";

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin log table; static aggregate query with internal table name.
		$rows = $wpdb->get_results( $sql, ARRAY_A );

		if ( ! is_array( $rows ) ) {
			return array();
		}

		$counts = array();

		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) || ! isset( $row['country'] ) ) {
				continue;
			}

			$counts[ (string) $row['country'] ] = isset( $row['total'] ) ? (int) $row['total'] : 0;
		}

		return $counts;
	}

	/**
	 * Deletes entries older than the given number of days.
	 *
	 * @param int $days Retention window in days.
	 *
	 * @return int Number of deleted rows.
	 */
	public static function deleteOlderThan( int $days ): int {
		global $wpdb;

		$table  = LogInstaller::tableName();
		$now    = strtotime( current_time( 'mysql', true ) . ' UTC' );
		$base   = false === $now ? time() : $now;
		$cutoff = gmdate( 'Y-m-d H:i:s', $base - ( max( 0, $days ) * 86400 ) );
		$sql    = "DELETE FROM {$table} WHERE created_at < %s";

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin log table; date value is prepared.
		$deleted = $wpdb->query( $wpdb->prepare( $sql, $cutoff ) );

		return false === $deleted ? 0 : (int) $deleted;
	}

	/**
	 * Removes all log entries.
	 *
	 * @return void
	 */
	public static function truncate(): void {
		global $wpdb;

		$table = LogInstaller::tableName();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Static TRUNCATE with internal table name.
		$wpdb->query( "TRUNCATE TABLE {$table}" );
	}
}
