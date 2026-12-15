<?php
/**
 * Plugin bootstrap and lifecycle hooks.
 *
 * @package GeoBlock
 */

declare( strict_types = 1 );

namespace GeoBlock;

use GeoBlock\Admin\SettingsPage;
use GeoBlock\Geo\DatabaseLocator;
use GeoBlock\Http\Gatekeeper;
use GeoBlock\Settings\Settings;
use GeoBlock\Support\Requirements;

defined( 'ABSPATH' ) || exit;

/**
 * Wires plugin hooks and lifecycle callbacks.
 */
final class Plugin {

	/**
	 * Registers lifecycle hooks and boot callbacks.
	 *
	 * @return void
	 */
	public static function boot(): void {
		if ( ! Requirements::satisfied() ) {
			return;
		}

		register_activation_hook( GEOB_FILE, array( self::class, 'activate' ) );
		register_deactivation_hook( GEOB_FILE, array( self::class, 'deactivate' ) );

		add_action( 'plugins_loaded', array( self::class, 'load_textdomain' ) );
		add_action( 'plugins_loaded', array( Settings::class, 'maybeMigrate' ) );
		add_action( 'plugins_loaded', array( Gatekeeper::class, 'boot' ), 10 );

		SettingsPage::register();
	}

	/**
	 * Seeds default options and protects the database directory on activation.
	 *
	 * @return void
	 */
	public static function activate(): void {
		Settings::installDefaults();
		Settings::maybeMigrate();
		DatabaseLocator::ensureDirectory();
	}

	/**
	 * Clears runtime state on deactivation.
	 *
	 * @return void
	 */
	public static function deactivate(): void {
		// Scheduled cleanup events are registered in task 09.
	}

	/**
	 * Loads translations from the plugin languages directory.
	 *
	 * @return void
	 */
	public static function load_textdomain(): void {
		load_plugin_textdomain( 'geo-block', false, dirname( plugin_basename( GEOB_FILE ) ) . '/languages' );
	}
}
