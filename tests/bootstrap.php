<?php
/**
 * PHPUnit bootstrap for tests that do not need a WordPress installation.
 *
 * @package GeoBlock
 */

declare( strict_types = 1 );

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', dirname( __DIR__ ) . '/' );
}

$geob_autoload = dirname( __DIR__ ) . '/vendor/autoload.php';

if ( is_readable( $geob_autoload ) ) {
	require_once $geob_autoload;
}

require_once __DIR__ . '/stubs/wp-functions.php';
