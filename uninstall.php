<?php
/**
 * Removes plugin data when the plugin is deleted from the plugins screen.
 *
 * @package GeoBlock
 */

declare( strict_types = 1 );

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

delete_option( 'geob_settings' );
delete_option( 'geob_settings_version' );
delete_option( 'geob_db_version' );

// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fixed plugin table name built from the WordPress prefix.
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}geob_log" );

wp_clear_scheduled_hook( 'geob_daily_cleanup' );
