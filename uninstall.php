<?php
/**
 * Removes plugin data when the plugin is deleted from the plugins screen.
 *
 * @package GeoBlock
 */

declare( strict_types = 1 );

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'geob_settings' );
delete_option( 'geob_settings_version' );
delete_option( 'geob_db_version' );

// The log table, scheduled events and uploaded database are cleaned up in task 09.
