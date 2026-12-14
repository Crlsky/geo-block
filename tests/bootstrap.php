<?php
/**
 * PHPUnit bootstrap for tests that do not need a WordPress installation.
 *
 * @package GeoBlock
 */

declare( strict_types = 1 );

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', sys_get_temp_dir() . '/' );
}

$geob_autoload = dirname( __DIR__ ) . '/vendor/autoload.php';

if ( is_readable( $geob_autoload ) ) {
	require_once $geob_autoload;
}

// WordPress function stubs and the first unit tests are added in task 11.
