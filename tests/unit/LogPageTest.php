<?php
/**
 * Admin log page unit tests.
 *
 * @package GeoBlock
 */

declare( strict_types = 1 );

namespace GeoBlock\Tests\Unit;

use GeoBlock\Admin\LogPage;
use PHPUnit\Framework\TestCase;

/**
 * Covers registration, capability checks and rendering/escaping.
 */
final class LogPageTest extends TestCase {

	/**
	 * Fake wpdb.
	 *
	 * @var \GeobTestWpdb
	 */
	private \GeobTestWpdb $wpdb;

	/**
	 * Resets hooks and globals.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		geob_test_reset_options();
		$this->wpdb = new \GeobTestWpdb();
		$GLOBALS['wpdb'] = $this->wpdb;
		$GLOBALS['geob_test_hooks'] = array();
		$GLOBALS['geob_test_hook_priorities'] = array();
		$GLOBALS['geob_test_filter_args'] = array();
		$GLOBALS['geob_test_can'] = array( 'manage_options' => true );
		unset(
			$GLOBALS['geob_test_management_page'],
			$GLOBALS['geob_test_wp_die'],
			$GLOBALS['geob_test_paginate_links']
		);
	}

	/**
	 * Restores globals.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		unset(
			$GLOBALS['wpdb'],
			$GLOBALS['geob_test_can'],
			$GLOBALS['geob_test_management_page'],
			$GLOBALS['geob_test_wp_die']
		);
	}

	/**
	 * Registration adds the Tools page and clear action.
	 *
	 * @return void
	 */
	public function test_registers_page_and_clear_action(): void {
		LogPage::register();

		$this->assertArrayHasKey( 'admin_menu', $GLOBALS['geob_test_hooks'] );
		$this->assertArrayHasKey( 'admin_post_geob_clear_log', $GLOBALS['geob_test_hooks'] );

		LogPage::addMenu();

		$this->assertSame( 'geo-block-log', $GLOBALS['geob_test_management_page']['slug'] );
		$this->assertSame( 'manage_options', $GLOBALS['geob_test_management_page']['capability'] );
		$this->assertSame( array( LogPage::class, 'render' ), $GLOBALS['geob_test_management_page']['callback'] );
	}

	/**
	 * Empty log renders the form and nonce.
	 *
	 * @return void
	 */
	public function test_renders_empty_log_with_clear_form(): void {
		$this->wpdb->var_return = 0;

		$html = $this->render();

		$this->assertStringContainsString( 'Total entries: 0', $html );
		$this->assertStringContainsString( 'No blocked requests have been logged yet.', $html );
		$this->assertStringContainsString( 'action="http://example.test/wp-admin/admin-post.php"', $html );
		$this->assertStringContainsString( 'name="_wpnonce" value="nonce-geob_clear_log"', $html );
		$this->assertStringContainsString( 'Clear log', $html );
	}

	/**
	 * Rows are rendered with escaping and country names.
	 *
	 * @return void
	 */
	public function test_renders_rows_with_escaping(): void {
		$this->wpdb->var_return = 1;
		$this->wpdb->results_queue = array(
			array(
				array(
					'id'          => '1',
					'created_at'  => '2026-01-10 12:00:00',
					'ip'          => '<script>1.2.3.4</script>',
					'country'     => 'DE',
					'area'        => 'frontend',
					'request_uri' => '/<b>page</b>',
					'user_agent'  => '<script>ua</script>',
					'reason'      => 'blocked',
				),
			),
			array(
				array(
					'country' => 'DE',
					'total'   => '1',
				),
			),
		);

		$html = $this->render();

		$this->assertStringNotContainsString( '<script>', $html );
		$this->assertStringContainsString( '&lt;script&gt;1.2.3.4&lt;/script&gt;', $html );
		$this->assertStringContainsString( 'Niemcy (DE)', $html );
		$this->assertStringContainsString( 'frontend', $html );
		$this->assertStringContainsString( '2026-01-10 12:00:00', $html );
	}

	/**
	 * Users without manage_options are stopped with 403.
	 *
	 * @return void
	 */
	public function test_requires_manage_options(): void {
		$GLOBALS['geob_test_can'] = array();

		$html = $this->render();

		$this->assertSame( '', $html );
		$this->assertSame( 403, $GLOBALS['geob_test_wp_die']['code'] );
	}

	/**
	 * Captures the rendered page.
	 *
	 * @return string
	 */
	private function render(): string {
		ob_start();
		LogPage::render();

		return (string) ob_get_clean();
	}
}
