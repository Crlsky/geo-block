<?php
/**
 * Daily log retention cleanup.
 *
 * @package GeoBlock
 */

declare( strict_types = 1 );

namespace GeoBlock\Log;

use GeoBlock\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Schedules and runs the daily log retention cleanup.
 */
final class Cleanup {

	/**
	 * Cron hook name.
	 */
	public const HOOK = 'geob_daily_cleanup';

	/**
	 * Schedules the daily cleanup event.
	 *
	 * @return void
	 */
	public static function schedule(): void {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::HOOK );
	}

	/**
	 * Removes the scheduled cleanup event.
	 *
	 * @return void
	 */
	public static function unschedule(): void {
		wp_clear_scheduled_hook( self::HOOK );
	}

	/**
	 * Deletes entries older than the configured retention window.
	 *
	 * Runs regardless of log_enabled: retention applies to existing rows even
	 * after logging has been switched off.
	 *
	 * @return void
	 */
	public static function run(): void {
		LogRepository::deleteOlderThan( Settings::retentionDays() );
	}
}
