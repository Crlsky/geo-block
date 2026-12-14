<?php
/**
 * Plugin settings storage.
 *
 * @package GeoBlock
 */

declare( strict_types = 1 );

namespace GeoBlock\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Option names, defaults and default installation.
 *
 * Typed getters, sanitization and migrations live in task 02.
 */
final class Settings {

	/**
	 * Option holding the settings array.
	 */
	public const OPTION = 'geob_settings';

	/**
	 * Option holding the settings schema version.
	 */
	public const VERSION_OPTION = 'geob_settings_version';

	/**
	 * Current settings schema version.
	 */
	public const SCHEMA_VERSION = 1;

	/**
	 * Returns the complete default settings array.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		return array(
			'enabled'            => true,
			'mode'               => 'allow',
			'countries'          => array( 'PL' ),
			'redirect_url'       => '',
			'fallback_status'    => 403,
			'areas'              => array(
				'frontend'    => true,
				'woocommerce' => true,
				'ajax'        => true,
				'rest'        => true,
				'login'       => true,
				'admin'       => true,
				'feeds'       => true,
				'sitemap'     => true,
				'cron'        => true,
			),
			'bypass'             => array(
				'logged_in'   => true,
				'capability'  => 'manage_options',
				'trusted_ips' => array(),
				'search_bots' => true,
			),
			'fail_mode'          => 'open',
			'log_enabled'        => false,
			'log_retention_days' => 30,
			'db_path'            => self::default_database_path(),
		);
	}

	/**
	 * Stores default settings when the plugin runs for the first time.
	 *
	 * @return void
	 */
	public static function installDefaults(): void {
		if ( false === get_option( self::OPTION, false ) ) {
			add_option( self::OPTION, self::defaults() );
			add_option( self::VERSION_OPTION, self::SCHEMA_VERSION );
		}
	}

	/**
	 * Builds the default GeoLite2 database path inside the uploads directory.
	 *
	 * @return string Absolute path or an empty string when uploads are unavailable.
	 */
	private static function default_database_path(): string {
		$uploads = wp_get_upload_dir();

		if ( ! is_array( $uploads ) || empty( $uploads['basedir'] ) ) {
			return '';
		}

		return trailingslashit( $uploads['basedir'] ) . 'geo-block/GeoLite2-Country.mmdb';
	}
}
