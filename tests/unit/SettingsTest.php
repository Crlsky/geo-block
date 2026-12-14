<?php
/**
 * Settings storage unit tests.
 *
 * @package GeoBlock
 */

declare( strict_types = 1 );

namespace GeoBlock\Tests\Unit;

use GeoBlock\Settings\Settings;
use PHPUnit\Framework\TestCase;

/**
 * Covers defaults, merging, typed getters, updates and migration.
 */
final class SettingsTest extends TestCase {

	/**
	 * Resets the option store between tests.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		geob_test_reset_options();
		Settings::flushCache();
	}

	/**
	 * A partial stored option is completed with defaults.
	 *
	 * @return void
	 */
	public function test_all_merges_defaults_over_partial_option(): void {
		update_option( Settings::OPTION, array( 'mode' => 'block' ) );

		$settings = Settings::all();

		$this->assertSame( 'block', $settings['mode'] );
		$this->assertSame( array( 'PL' ), $settings['countries'] );
		$this->assertTrue( $settings['areas']['frontend'] );
	}

	/**
	 * Nested groups are merged recursively.
	 *
	 * @return void
	 */
	public function test_all_merges_nested_groups(): void {
		update_option( Settings::OPTION, array( 'bypass' => array( 'trusted_ips' => array( '1.2.3.4' ) ) ) );

		$this->assertSame( array( '1.2.3.4' ), Settings::trustedIps() );
		$this->assertSame( 'manage_options', Settings::bypassCapability() );
		$this->assertTrue( Settings::bypassLoggedIn() );
	}

	/**
	 * A stored value with the wrong shape cannot corrupt the structure.
	 *
	 * @return void
	 */
	public function test_all_ignores_wrong_value_shape(): void {
		update_option(
			Settings::OPTION,
			array(
				'countries' => 'PL',
				'areas'     => 'frontend',
			)
		);

		$this->assertSame( array( 'PL' ), Settings::countries() );
		$this->assertTrue( Settings::area( 'frontend' ) );
		$this->assertTrue( Settings::area( 'cron' ) );
	}

	/**
	 * Unknown area names are reported as unprotected.
	 *
	 * @return void
	 */
	public function test_unknown_area_is_false(): void {
		$this->assertFalse( Settings::area( 'nonexistent' ) );
	}

	/**
	 * An invalid value written through update() keeps the previous setting.
	 *
	 * @return void
	 */
	public function test_update_rejects_invalid_value(): void {
		Settings::installDefaults();
		Settings::flushCache();

		$this->assertTrue( Settings::update( array( 'mode' => 'banana' ) ) );

		Settings::flushCache();

		$this->assertSame( 'allow', Settings::mode() );
	}

	/**
	 * A partial update leaves the other settings untouched.
	 *
	 * @return void
	 */
	public function test_partial_update_preserves_other_values(): void {
		Settings::installDefaults();
		Settings::flushCache();

		Settings::update( array( 'mode' => 'block' ) );
		Settings::flushCache();
		Settings::update( array( 'countries' => array( 'DE', 'FR' ) ) );
		Settings::flushCache();

		$this->assertSame( 'block', Settings::mode() );
		$this->assertSame( array( 'DE', 'FR' ), Settings::countries() );
		$this->assertTrue( Settings::enabled() );
	}

	/**
	 * A successful update bumps the schema version.
	 *
	 * @return void
	 */
	public function test_update_bumps_schema_version(): void {
		Settings::installDefaults();
		Settings::flushCache();

		$this->assertSame( Settings::SCHEMA_VERSION, get_option( Settings::VERSION_OPTION ) );
	}

	/**
	 * Activating twice never overwrites configured values.
	 *
	 * @return void
	 */
	public function test_install_defaults_is_idempotent(): void {
		Settings::installDefaults();
		Settings::flushCache();
		Settings::update( array( 'mode' => 'block' ) );
		Settings::flushCache();

		Settings::installDefaults();
		Settings::flushCache();

		$this->assertSame( 'block', Settings::mode() );
	}

	/**
	 * Migration fills in keys missing from an older option.
	 *
	 * @return void
	 */
	public function test_maybe_migrate_adds_missing_keys(): void {
		add_option(
			Settings::OPTION,
			array(
				'mode'      => 'block',
				'countries' => array( 'DE' ),
			)
		);

		Settings::maybeMigrate();

		$stored = get_option( Settings::OPTION );

		$this->assertArrayHasKey( 'areas', $stored );
		$this->assertArrayHasKey( 'bypass', $stored );
		$this->assertSame( 'block', $stored['mode'] );
		$this->assertSame( array( 'DE' ), $stored['countries'] );
		$this->assertSame( Settings::SCHEMA_VERSION, get_option( Settings::VERSION_OPTION ) );
	}

	/**
	 * Migration does not touch an option written by a newer plugin version.
	 *
	 * @return void
	 */
	public function test_maybe_migrate_skips_newer_schema(): void {
		add_option( Settings::OPTION, array( 'mode' => 'block' ) );
		add_option( Settings::VERSION_OPTION, Settings::SCHEMA_VERSION + 5 );

		Settings::maybeMigrate();

		$this->assertSame( Settings::SCHEMA_VERSION + 5, get_option( Settings::VERSION_OPTION ) );
	}

	/**
	 * No option yet means activation-time defaults are stored.
	 *
	 * @return void
	 */
	public function test_maybe_migrate_installs_defaults_when_missing(): void {
		Settings::maybeMigrate();
		Settings::flushCache();

		$this->assertSame( Settings::defaults(), get_option( Settings::OPTION ) );
		$this->assertSame( 'allow', Settings::mode() );
	}

	/**
	 * The retention getter clamps a corrupted stored value.
	 *
	 * @return void
	 */
	public function test_retention_days_are_clamped_on_read(): void {
		update_option( Settings::OPTION, array( 'log_retention_days' => 9999 ) );

		$this->assertSame( 365, Settings::retentionDays() );
	}

	/**
	 * An empty stored database path falls back to the uploads default.
	 *
	 * @return void
	 */
	public function test_db_path_falls_back_to_default(): void {
		update_option( Settings::OPTION, array( 'db_path' => '' ) );

		$this->assertSame(
			'/var/www/html/wp-content/uploads/geo-block/GeoLite2-Country.mmdb',
			Settings::dbPath()
		);
	}

	/**
	 * The sanitize callback always returns a complete array.
	 *
	 * @return void
	 */
	public function test_sanitize_callback_handles_non_array_input(): void {
		$this->assertSame( Settings::defaults(), Settings::sanitizeCallback( null ) );
	}
}
