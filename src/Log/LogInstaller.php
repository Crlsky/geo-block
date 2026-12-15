<?php
/**
 * Log table schema installer.
 *
 * @package GeoBlock
 */

declare( strict_types = 1 );

namespace GeoBlock\Log;

defined( 'ABSPATH' ) || exit;

/**
 * Creates and upgrades the block log table.
 */
final class LogInstaller {

	/**
	 * Current table schema version.
	 */
	public const SCHEMA_VERSION = 1;

	/**
	 * Option storing the installed schema version.
	 */
	public const OPTION = 'geob_db_version';

	/**
	 * Returns the fully prefixed log table name.
	 *
	 * @return string
	 */
	public static function tableName(): string {
		global $wpdb;

		return $wpdb->prefix . 'geob_log';
	}

	/**
	 * Creates or updates the log table.
	 *
	 * @return void
	 */
	public static function install(): void {
		global $wpdb;

		if ( ! function_exists( 'dbDelta' ) ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		}

		$table           = self::tableName();
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			created_at datetime NOT NULL,
			ip varchar(45) NOT NULL,
			country char(2) NOT NULL,
			area varchar(20) NOT NULL,
			request_uri varchar(255) NOT NULL,
			user_agent varchar(255) NOT NULL,
			reason varchar(32) NOT NULL,
			PRIMARY KEY  (id),
			KEY created_at (created_at),
			KEY country (country)
		) {$charset_collate} ENGINE=InnoDB;";

		dbDelta( $sql );

		update_option( self::OPTION, self::SCHEMA_VERSION );
	}

	/**
	 * Installs the table when the stored schema version is behind.
	 *
	 * @return void
	 */
	public static function maybeUpgrade(): void {
		$version = (int) get_option( self::OPTION, 0 );

		if ( $version >= self::SCHEMA_VERSION ) {
			return;
		}

		self::install();
	}
}
