<?php
/**
 * PHPUnit bootstrap for tests that do not need a WordPress installation.
 *
 * @package GeoBlock
 */

declare( strict_types = 1 );

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', rtrim( sys_get_temp_dir(), '/\\' ) . '/geob-wp/' );
}

if ( ! defined( 'GEOB_VERSION' ) ) {
	define( 'GEOB_VERSION', '0.1.0' );
}

if ( ! defined( 'GEOB_FILE' ) ) {
	define( 'GEOB_FILE', dirname( __DIR__ ) . '/geo-block.php' );
}

if ( ! defined( 'GEOB_DIR' ) ) {
	define( 'GEOB_DIR', dirname( __DIR__ ) . '/' );
}

if ( ! defined( 'GEOB_URL' ) ) {
	define( 'GEOB_URL', 'http://example.test/wp-content/plugins/geo-block/' );
}

if ( ! defined( 'HOUR_IN_SECONDS' ) ) {
	define( 'HOUR_IN_SECONDS', 3600 );
}

if ( ! defined( 'ARRAY_A' ) ) {
	define( 'ARRAY_A', 'ARRAY_A' );
}

$geob_autoload = dirname( __DIR__ ) . '/vendor/autoload.php';

if ( is_readable( $geob_autoload ) ) {
	require_once $geob_autoload;
}

require_once __DIR__ . '/stubs/wp-functions.php';
require_once __DIR__ . '/stubs/wp-admin.php';
require_once __DIR__ . '/stubs/wp-db.php';
require_once __DIR__ . '/stubs/wp-cli.php';

