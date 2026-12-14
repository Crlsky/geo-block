<?php
/**
 * Settings page render tests.
 *
 * @package GeoBlock
 */

declare( strict_types = 1 );

namespace GeoBlock\Tests\Unit;

use GeoBlock\Admin\SettingsPage;
use GeoBlock\Geo\DatabaseStatus;
use GeoBlock\Settings\Settings;
use PHPUnit\Framework\TestCase;

/**
 * Covers registration, form output, escaping and the inline warnings.
 */
final class SettingsPageTest extends TestCase {

	/**
	 * Resets options, cache and recorded hooks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		geob_test_reset_options();
		Settings::flushCache();

		$GLOBALS['geob_test_hooks']               = array();
		$GLOBALS['geob_test_sections']            = array();
		$GLOBALS['geob_test_fields']              = array();
		$GLOBALS['geob_test_registered_settings'] = array();
		$GLOBALS['geob_test_options_page']        = array();
	}

	/**
	 * Captures the rendered page markup.
	 *
	 * @return string
	 */
	private function renderPage(): string {
		ob_start();
		SettingsPage::render();

		return (string) ob_get_clean();
	}

	/**
	 * The page and the option are registered with the right capability.
	 *
	 * @return void
	 */
	public function test_registers_page_and_settings(): void {
		SettingsPage::register();

		$this->assertArrayHasKey( 'admin_menu', $GLOBALS['geob_test_hooks'] );
		$this->assertArrayHasKey( 'admin_init', $GLOBALS['geob_test_hooks'] );
		$this->assertArrayHasKey( 'admin_enqueue_scripts', $GLOBALS['geob_test_hooks'] );

		SettingsPage::addMenu();

		$this->assertSame( 'geo-block', $GLOBALS['geob_test_options_page']['slug'] );
		$this->assertSame( 'manage_options', $GLOBALS['geob_test_options_page']['capability'] );

		SettingsPage::registerSettings();

		$registered = $GLOBALS['geob_test_registered_settings'][ Settings::OPTION ];

		$this->assertSame( SettingsPage::GROUP, $registered['group'] );
		$this->assertSame( array( Settings::class, 'sanitizeCallback' ), $registered['args']['sanitize_callback'] );
		$this->assertFalse( $registered['args']['show_in_rest'] );
		$this->assertSame( Settings::defaults(), $registered['args']['default'] );

		$this->assertSame(
			array( 'geob_general', 'geob_response', 'geob_areas', 'geob_bypass', 'geob_advanced' ),
			array_keys( $GLOBALS['geob_test_sections'] )
		);
	}

	/**
	 * Every option key is present in the rendered form.
	 *
	 * @return void
	 */
	public function test_form_contains_all_fields(): void {
		SettingsPage::registerSettings();

		$html = $this->renderPage();

		foreach ( array( 'enabled', 'mode', 'countries', 'redirect_url', 'fallback_status', 'fail_mode', 'db_path', 'log_enabled', 'log_retention_days' ) as $key ) {
			$this->assertStringContainsString( 'geob_settings[' . $key . ']', $html, 'Missing field: ' . $key );
		}

		foreach ( array_keys( Settings::defaults()['areas'] ) as $area ) {
			$this->assertStringContainsString( 'name="geob_settings[areas][' . $area . ']"', $html );
		}

		$this->assertStringContainsString( 'name="geob_settings[bypass][logged_in]"', $html );
		$this->assertStringContainsString( 'name="geob_settings[bypass][capability]"', $html );
		$this->assertStringContainsString( 'name="geob_settings[bypass][trusted_ips]"', $html );
		$this->assertStringContainsString( 'name="geob_settings[bypass][search_bots]"', $html );
	}

	/**
	 * Checkboxes are paired with a hidden zero and the country marker is sent.
	 *
	 * @return void
	 */
	public function test_checkboxes_have_hidden_companions(): void {
		SettingsPage::registerSettings();

		$html = $this->renderPage();

		$this->assertStringContainsString( '<input type="hidden" name="geob_settings[enabled]" value="0"', $html );
		$this->assertStringContainsString( '<input type="hidden" name="geob_settings[bypass][logged_in]" value="0"', $html );
		$this->assertStringContainsString( '<input type="hidden" name="geob_settings[areas][frontend]" value="0"', $html );
		$this->assertStringContainsString( '<input type="hidden" name="geob_settings[log_enabled]" value="0"', $html );
		$this->assertStringContainsString( 'name="geob_settings[countries][]" value=""', $html );
	}

	/**
	 * The country picker lists popular entries first and the rest by name.
	 *
	 * @return void
	 */
	public function test_country_picker_lists_countries(): void {
		SettingsPage::registerSettings();

		$html = $this->renderPage();

		$this->assertStringContainsString( '<option value="PL"', $html );
		$this->assertStringContainsString( 'selected="selected"', $html );
		$this->assertStringContainsString( 'Polska (PL)', $html );
		$this->assertStringContainsString( 'label="Popular"', $html );
		$this->assertStringContainsString( 'label="All countries"', $html );

		$this->assertLessThan(
			strpos( $html, 'Albania (AL)' ),
			strpos( $html, 'Afganistan (AF)' )
		);
	}

	/**
	 * Risky configurations produce visible warnings.
	 *
	 * @return void
	 */
	public function test_warnings_are_rendered(): void {
		Settings::installDefaults();
		Settings::flushCache();
		Settings::update(
			array(
				'countries' => array(),
				'fail_mode' => 'closed',
			)
		);
		Settings::flushCache();

		$html = $this->renderPage();

		$this->assertStringContainsString( 'No countries are selected in allow list mode', $html );
		$this->assertStringContainsString( 'trusted IP list is empty', $html );
		$this->assertStringContainsString( 'search engine bot bypass', $html );
		$this->assertStringContainsString( 'GeoLite2 database is missing', $html );
		$this->assertStringContainsString( 'notice-error', $html );
		$this->assertStringContainsString( 'notice-warning', $html );
	}

	/**
	 * Values coming from the option are escaped on output.
	 *
	 * @return void
	 */
	public function test_output_is_escaped(): void {
		SettingsPage::registerSettings();

		$settings = Settings::defaults();

		$settings['redirect_url']          = 'https://example.com/"><script>alert(1)</script>';
		$settings['bypass']['capability']  = 'manage_options"><script>alert(2)</script>';
		$settings['bypass']['trusted_ips'] = array( '10.0.0.1"><script>alert(3)</script>' );

		update_option( Settings::OPTION, $settings );
		Settings::flushCache();

		$html = $this->renderPage();

		$this->assertStringNotContainsString( '<script>alert(', $html );
		$this->assertStringContainsString( '&lt;script&gt;', $html );
	}

	/**
	 * The status box reports the database path and plugin version.
	 *
	 * @return void
	 */
	public function test_status_box_reports_database(): void {
		$status = DatabaseStatus::inspect();

		$html = $this->renderPage();

		$this->assertStringContainsString( 'Plugin version', $html );
		$this->assertStringContainsString( GEOB_VERSION, $html );
		$this->assertStringContainsString( htmlspecialchars( $status->path, ENT_QUOTES, 'UTF-8' ), $html );
		$this->assertStringContainsString( 'File not found', $html );
	}

	/**
	 * The plugins screen gets a Settings link.
	 *
	 * @return void
	 */
	public function test_action_links_add_settings_link(): void {
		$links = SettingsPage::actionLinks( array( 'deactivate' => '<a href="#">Deactivate</a>' ) );

		$this->assertCount( 2, $links );
		$this->assertStringContainsString( 'options-general.php?page=geo-block', $links[0] );
	}

	/**
	 * A posted form array is sanitized end to end.
	 *
	 * @return void
	 */
	public function test_sanitize_callback_processes_form_post(): void {
		$clean = Settings::sanitizeCallback(
			array(
				'mode'         => 'block',
				'countries'    => array( '', 'de' ),
				'enabled'      => '0',
				'areas'        => array( 'login' => '0' ),
				'bypass'       => array( 'trusted_ips' => "10.0.0.0/8\nbad" ),
				'redirect_url' => 'https://example.com/x',
			)
		);

		$this->assertSame( 'block', $clean['mode'] );
		$this->assertSame( array( 'DE' ), $clean['countries'] );
		$this->assertFalse( $clean['enabled'] );
		$this->assertFalse( $clean['areas']['login'] );
		$this->assertTrue( $clean['areas']['rest'] );
		$this->assertSame( array( '10.0.0.0/8' ), $clean['bypass']['trusted_ips'] );
		$this->assertSame( 'https://example.com/x', $clean['redirect_url'] );
	}
}
