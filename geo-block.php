<?php
/**
 * Plugin Name:       Geo Block
 * Plugin URI:        https://empiria.pl/
 * Description:       Restricts site access based on the visitor IP country resolved from a local MaxMind GeoLite2 database.
 * Version:           0.1.0
 * Requires at least: 6.4
 * Requires PHP:      8.1
 * Author:            Empiria
 * Author URI:        https://empiria.pl/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       geo-block
 * Domain Path:       /languages
 *
 * @package GeoBlock
 */

declare( strict_types = 1 );

defined( 'ABSPATH' ) || exit;

define( 'GEOB_VERSION', '0.1.0' );
define( 'GEOB_FILE', __FILE__ );
define( 'GEOB_DIR', plugin_dir_path( __FILE__ ) );
define( 'GEOB_URL', plugin_dir_url( __FILE__ ) );

/*
 * Composer autoload is used when dependencies are installed. The minimal PSR-4 fallback
 * below keeps settings and the admin UI usable on hosts without Composer; GeoIP lookups
 * degrade gracefully to the configured fail mode when the MaxMind library is missing.
 */
$geob_autoload = GEOB_DIR . 'vendor/autoload.php';

if ( is_readable( $geob_autoload ) ) {
	require_once $geob_autoload;
}

spl_autoload_register(
	static function ( string $class_name ): void {
		$prefix = 'GeoBlock\\';

		if ( ! str_starts_with( $class_name, $prefix ) ) {
			return;
		}

		$relative = substr( $class_name, strlen( $prefix ) );
		$path     = GEOB_DIR . 'src/' . str_replace( '\\', '/', $relative ) . '.php';

		if ( is_readable( $path ) ) {
			require_once $path;
		}
	}
);

if ( class_exists( \GeoBlock\Plugin::class ) ) {
	\GeoBlock\Plugin::boot();
}
