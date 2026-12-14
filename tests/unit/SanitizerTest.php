<?php
/**
 * Sanitizer unit tests.
 *
 * @package GeoBlock
 */

declare( strict_types = 1 );

namespace GeoBlock\Tests\Unit;

use GeoBlock\Settings\Sanitizer;
use GeoBlock\Settings\Settings;
use PHPUnit\Framework\TestCase;

/**
 * Covers validation and normalisation of the settings array.
 */
final class SanitizerTest extends TestCase {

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
	 * Empty input yields the defaults.
	 *
	 * @return void
	 */
	public function test_empty_input_returns_defaults(): void {
		$this->assertSame( Settings::defaults(), Sanitizer::sanitize( array() ) );
	}

	/**
	 * Unknown keys never reach the option.
	 *
	 * @return void
	 */
	public function test_unknown_keys_are_dropped(): void {
		$clean = Sanitizer::sanitize(
			array(
				'evil' => '<script>alert(1)</script>',
				'mode' => 'block',
			)
		);

		$this->assertArrayNotHasKey( 'evil', $clean );
		$this->assertSame( 'block', $clean['mode'] );
	}

	/**
	 * An unknown mode falls back to the allow list.
	 *
	 * @return void
	 */
	public function test_invalid_mode_falls_back_to_allow(): void {
		$this->assertSame( 'allow', Sanitizer::sanitize( array( 'mode' => 'banana' ) )['mode'] );
		$this->assertSame( 'allow', Sanitizer::sanitize( array( 'mode' => array( 'block' ) ) )['mode'] );
	}

	/**
	 * Enumerated values are case insensitive.
	 *
	 * @return void
	 */
	public function test_enum_values_are_normalised(): void {
		$clean = Sanitizer::sanitize(
			array(
				'mode'      => ' BLOCK ',
				'fail_mode' => 'CLOSED',
			)
		);

		$this->assertSame( 'block', $clean['mode'] );
		$this->assertSame( 'closed', $clean['fail_mode'] );
	}

	/**
	 * Unknown fail mode falls back to fail open.
	 *
	 * @return void
	 */
	public function test_invalid_fail_mode_falls_back_to_open(): void {
		$this->assertSame( 'open', Sanitizer::sanitize( array( 'fail_mode' => 'maybe' ) )['fail_mode'] );
	}

	/**
	 * Fallback status accepts 403 and 404 only.
	 *
	 * @return void
	 */
	public function test_fallback_status_is_restricted(): void {
		$this->assertSame( 404, Sanitizer::sanitize( array( 'fallback_status' => 404 ) )['fallback_status'] );
		$this->assertSame( 404, Sanitizer::sanitize( array( 'fallback_status' => '404' ) )['fallback_status'] );
		$this->assertSame( 403, Sanitizer::sanitize( array( 'fallback_status' => 500 ) )['fallback_status'] );
		$this->assertSame( 403, Sanitizer::sanitize( array( 'fallback_status' => 'teapot' ) )['fallback_status'] );
	}

	/**
	 * Country codes are upper cased, filtered, deduplicated and sorted.
	 *
	 * @return void
	 */
	public function test_countries_are_normalised(): void {
		$clean = Sanitizer::sanitize(
			array(
				'countries' => array( 'pl', 'DE', 'zz', 'fr', 'de', 42 ),
			)
		);

		$this->assertSame( array( 'DE', 'FR', 'PL' ), $clean['countries'] );
	}

	/**
	 * A country list that is not an array keeps the default.
	 *
	 * @return void
	 */
	public function test_countries_not_an_array_keeps_default(): void {
		$this->assertSame( array( 'PL' ), Sanitizer::sanitize( array( 'countries' => 'PL,DE' ) )['countries'] );
	}

	/**
	 * A list of junk codes falls back to the default instead of wiping it.
	 *
	 * @return void
	 */
	public function test_unknown_country_codes_keep_default(): void {
		$this->assertSame( array( 'PL' ), Sanitizer::sanitize( array( 'countries' => array( 'XX', 'YY' ) ) )['countries'] );
	}

	/**
	 * An explicitly empty list is a valid configuration.
	 *
	 * @return void
	 */
	public function test_explicit_empty_country_list_is_kept(): void {
		$this->assertSame( array(), Sanitizer::sanitize( array( 'countries' => array() ) )['countries'] );
	}

	/**
	 * The admin form posts an empty marker so an unchecked list is preserved.
	 *
	 * @return void
	 */
	public function test_empty_marker_clears_countries(): void {
		$this->assertSame( array(), Sanitizer::sanitize( array( 'countries' => array( '' ) ) )['countries'] );
		$this->assertSame( array( 'PL' ), Sanitizer::sanitize( array( 'countries' => array( '', 'PL' ) ) )['countries'] );
	}

	/**
	 * Redirect URLs must use http or https and carry a host.
	 *
	 * @return void
	 */
	public function test_redirect_url_is_validated(): void {
		$this->assertSame( '', Sanitizer::sanitize( array( 'redirect_url' => 'javascript:alert(1)' ) )['redirect_url'] );
		$this->assertSame( '', Sanitizer::sanitize( array( 'redirect_url' => 'ftp://example.com/x' ) )['redirect_url'] );
		$this->assertSame( '', Sanitizer::sanitize( array( 'redirect_url' => 'not a url' ) )['redirect_url'] );
		$this->assertSame( '', Sanitizer::sanitize( array( 'redirect_url' => '' ) )['redirect_url'] );

		$this->assertSame(
			'https://example.com/blocked',
			Sanitizer::sanitize( array( 'redirect_url' => '  https://example.com/blocked  ' ) )['redirect_url']
		);

		$this->assertSame(
			'http://example.com',
			Sanitizer::sanitize( array( 'redirect_url' => 'http://example.com' ) )['redirect_url']
		);
	}

	/**
	 * Invalid trusted entries are dropped, duplicates removed.
	 *
	 * @return void
	 */
	public function test_trusted_ips_are_validated(): void {
		$clean = Sanitizer::sanitize(
			array(
				'bypass' => array(
					'trusted_ips' => array(
						'10.0.0.0/8',
						'10.0.0.0/33',
						'1.2.3.4',
						'garbage',
						'2001:db8::/32',
						'2001:db8::/129',
						'1.2.3.4',
					),
				),
			)
		);

		$this->assertSame(
			array( '10.0.0.0/8', '1.2.3.4', '2001:db8::/32' ),
			$clean['bypass']['trusted_ips']
		);
	}

	/**
	 * A textarea value is split on whitespace and commas.
	 *
	 * @return void
	 */
	public function test_trusted_ips_accept_a_string(): void {
		$clean = Sanitizer::sanitize(
			array(
				'bypass' => array(
					'trusted_ips' => "10.0.0.0/8\n 192.168.1.1 , 192.168.1.1\n",
				),
			)
		);

		$this->assertSame( array( '10.0.0.0/8', '192.168.1.1' ), $clean['bypass']['trusted_ips'] );
	}

	/**
	 * Retention is clamped to 1-365 days; junk keeps the default.
	 *
	 * @return void
	 */
	public function test_retention_days_are_clamped(): void {
		$this->assertSame( 365, Sanitizer::sanitize( array( 'log_retention_days' => 999 ) )['log_retention_days'] );
		$this->assertSame( 1, Sanitizer::sanitize( array( 'log_retention_days' => 1 ) )['log_retention_days'] );
		$this->assertSame( 7, Sanitizer::sanitize( array( 'log_retention_days' => '7' ) )['log_retention_days'] );
		$this->assertSame( 30, Sanitizer::sanitize( array( 'log_retention_days' => 'abc' ) )['log_retention_days'] );
		$this->assertSame( 30, Sanitizer::sanitize( array( 'log_retention_days' => 0 ) )['log_retention_days'] );
	}

	/**
	 * The database path must be an .mmdb file inside uploads, without traversal.
	 *
	 * @return void
	 */
	public function test_database_path_is_restricted_to_uploads(): void {
		$default = Settings::defaults()['db_path'];
		$uploads = '/var/www/html/wp-content/uploads/geo-block/GeoLite2-Country.mmdb';

		$this->assertSame( $uploads, Sanitizer::sanitize( array( 'db_path' => $uploads ) )['db_path'] );
		$this->assertSame( $default, Sanitizer::sanitize( array( 'db_path' => '/tmp/GeoLite2-Country.mmdb' ) )['db_path'] );
		$this->assertSame( $default, Sanitizer::sanitize( array( 'db_path' => '/var/www/html/wp-content/uploads/shell.php' ) )['db_path'] );
		$this->assertSame(
			$default,
			Sanitizer::sanitize( array( 'db_path' => '/var/www/html/wp-content/uploads/../uploads/x.mmdb' ) )['db_path']
		);
		$this->assertSame( $default, Sanitizer::sanitize( array( 'db_path' => '' ) )['db_path'] );
		$this->assertSame( $default, Sanitizer::sanitize( array( 'db_path' => array( $uploads ) ) )['db_path'] );
	}

	/**
	 * Only known areas are accepted, unknown ones are dropped.
	 *
	 * @return void
	 */
	public function test_areas_accept_known_names_only(): void {
		$clean = Sanitizer::sanitize(
			array(
				'areas' => array(
					'frontend' => false,
					'bogus'    => true,
				),
			)
		);

		$this->assertFalse( $clean['areas']['frontend'] );
		$this->assertTrue( $clean['areas']['rest'] );
		$this->assertArrayNotHasKey( 'bogus', $clean['areas'] );
	}

	/**
	 * Toggles parse common form strings.
	 *
	 * @return void
	 */
	public function test_toggles_parse_form_strings(): void {
		$this->assertFalse( Sanitizer::sanitize( array( 'enabled' => '0' ) )['enabled'] );
		$this->assertTrue( Sanitizer::sanitize( array( 'enabled' => '1' ) )['enabled'] );
		$this->assertTrue( Sanitizer::sanitize( array( 'log_enabled' => 'on' ) )['log_enabled'] );
		$this->assertFalse( Sanitizer::sanitize( array( 'log_enabled' => 'off' ) )['log_enabled'] );
	}

	/**
	 * Absent toggles keep the default, so partial updates do not flip them.
	 *
	 * @return void
	 */
	public function test_absent_toggles_keep_default(): void {
		$clean = Sanitizer::sanitize( array( 'mode' => 'block' ) );

		$this->assertTrue( $clean['enabled'] );
		$this->assertTrue( $clean['bypass']['search_bots'] );
		$this->assertFalse( $clean['log_enabled'] );
	}

	/**
	 * The bypass capability must look like a WordPress capability name.
	 *
	 * @return void
	 */
	public function test_bypass_capability_is_normalised(): void {
		$this->assertSame( 'edit_posts', Sanitizer::sanitize( array( 'bypass' => array( 'capability' => 'Edit_Posts' ) ) )['bypass']['capability'] );
		$this->assertSame( 'manage_options', Sanitizer::sanitize( array( 'bypass' => array( 'capability' => 'editor-role' ) ) )['bypass']['capability'] );
		$this->assertSame( 'manage_options', Sanitizer::sanitize( array( 'bypass' => array( 'capability' => '' ) ) )['bypass']['capability'] );
	}
}
