<?php
/**
 * Responder unit tests.
 *
 * @package GeoBlock
 */

declare( strict_types = 1 );

namespace GeoBlock\Tests\Unit;

use GeoBlock\Http\Responder;
use GeoBlock\Settings\Settings;
use PHPUnit\Framework\TestCase;

/**
 * Covers redirect/fallback branches, loop protection and template selection.
 */
final class ResponderTest extends TestCase {

	/**
	 * Resets options, filters and globals.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		geob_test_reset_options();
		\GeoBlock\Settings\Settings::flushCache();
		$GLOBALS['geob_test_filters']  = array();
		$GLOBALS['geob_test_home_url'] = 'http://example.test';
		unset(
			$GLOBALS['geob_test_locate_template'],
			$GLOBALS['geob_test_bloginfo'],
			$GLOBALS['geob_test_status_header'],
			$GLOBALS['geob_test_nocache_headers'],
			$GLOBALS['geob_test_redirect'],
			$GLOBALS['geob_test_actions']
		);
	}

	/**
	 * Restores globals.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		unset(
			$GLOBALS['geob_test_home_url'],
			$GLOBALS['geob_test_locate_template'],
			$GLOBALS['geob_test_bloginfo']
		);
		$GLOBALS['geob_test_filters'] = array();
	}

	/**
	 * The plugin template is the default; theme and filter can override it.
	 *
	 * @return void
	 */
	public function test_template_path_resolution(): void {
		$this->assertSame( GEOB_DIR . 'templates/blocked.php', Responder::templatePath() );

		$theme = '/tmp/theme-geob-blocked.php';
		$GLOBALS['geob_test_locate_template'] = $theme;
		$this->assertSame( $theme, Responder::templatePath() );

		$GLOBALS['geob_test_filters']['geob_blocked_template'][] = static fn (): string => '/tmp/filtered.php';
		$this->assertSame( '/tmp/filtered.php', Responder::templatePath() );
	}

	/**
	 * External redirect returns 302 with no-store and no loop marker.
	 *
	 * @return void
	 */
	public function test_external_redirect(): void {
		$result = $this->runChild(
			"update_option( \GeoBlock\Settings\Settings::OPTION, array( 'redirect_url' => 'https://example.com/blocked' ) ); \GeoBlock\Settings\Settings::flushCache(); \$_SERVER['REQUEST_URI'] = '/'; \GeoBlock\Http\Responder::blocked( 'frontend', 'DE', 'blocked' );"
		);

		$this->assertSame( 'https://example.com/blocked', $result['state']['redirect']['location'] );
		$this->assertSame( 302, $result['state']['redirect']['status'] );
		$this->assertTrue( $result['state']['nocache'] );
		$this->assertSame( '', $result['output'] );
		$this->assertSame( 'geob_blocked', $result['state']['actions'][0]['hook'] );
	}

	/**
	 * Same-host redirect receives the geob=1 loop marker.
	 *
	 * @return void
	 */
	public function test_same_host_redirect_gets_marker(): void {
		$result = $this->runChild(
			"update_option( \GeoBlock\Settings\Settings::OPTION, array( 'redirect_url' => 'http://example.test/blocked' ) ); \GeoBlock\Settings\Settings::flushCache(); \$_SERVER['REQUEST_URI'] = '/'; \GeoBlock\Http\Responder::blocked( 'frontend', 'DE', 'blocked' );"
		);

		$this->assertSame( 'http://example.test/blocked?geob=1', $result['state']['redirect']['location'] );
		$this->assertSame( 302, $result['state']['redirect']['status'] );
		$this->assertTrue( $result['state']['nocache'] );
	}

	/**
	 * A request already on the same-host target path is not blocked.
	 *
	 * @return void
	 */
	public function test_same_target_page_is_excluded(): void {
		$result = $this->runChild(
			"update_option( \GeoBlock\Settings\Settings::OPTION, array( 'redirect_url' => 'http://example.test/blocked' ) ); \GeoBlock\Settings\Settings::flushCache(); \$_SERVER['REQUEST_URI'] = '/blocked?x=1'; \GeoBlock\Http\Responder::blocked( 'frontend', 'DE', 'blocked' ); echo 'AFTER';"
		);

		$this->assertSame( 'AFTER', $result['output'] );
		$this->assertNull( $result['state']['redirect'] );
		$this->assertSame( array(), $result['state']['actions'] );
	}

	/**
	 * Without a target the fallback page renders with configured status.
	 *
	 * @return void
	 */
	public function test_fallback_renders_error_page(): void {
		$result = $this->runChild(
			"update_option( \GeoBlock\Settings\Settings::OPTION, array( 'redirect_url' => '', 'fallback_status' => 404 ) ); \GeoBlock\Settings\Settings::flushCache(); \$_SERVER['REQUEST_URI'] = '/'; \GeoBlock\Http\Responder::blocked( 'frontend', 'DE', 'blocked' );"
		);

		$this->assertSame( 404, $result['state']['status'] );
		$this->assertNull( $result['state']['redirect'] );
		$this->assertTrue( $result['state']['nocache'] );
		$this->assertStringContainsString( 'This website is not available in your region.', $result['output'] );
		$this->assertStringContainsString( 'noindex, nofollow', $result['output'] );
	}

	/**
	 * The geob=1 query marker suppresses redirects and renders the error page.
	 *
	 * @return void
	 */
	public function test_loop_marker_forces_fallback(): void {
		$result = $this->runChild(
			"update_option( \GeoBlock\Settings\Settings::OPTION, array( 'redirect_url' => 'https://example.com/blocked' ) ); \GeoBlock\Settings\Settings::flushCache(); \$_SERVER['REQUEST_URI'] = '/'; \$_GET['geob'] = '1'; \GeoBlock\Http\Responder::blocked( 'frontend', 'DE', 'blocked' );"
		);

		$this->assertNull( $result['state']['redirect'] );
		$this->assertSame( 403, $result['state']['status'] );
		$this->assertStringContainsString( 'This website is not available in your region.', $result['output'] );
	}

	/**
	 * The template escapes the filtered message and site name.
	 *
	 * @return void
	 */
	public function test_template_escapes_output(): void {
		$GLOBALS['geob_test_bloginfo'] = array(
			'name'     => '<b>Site</b>',
			'language' => 'pl-PL',
		);

		$geob_message   = '<script>alert(1)</script>';
		$geob_language  = 'pl-PL';
		$geob_site_name = '<b>Site</b>';
		$geob_home_url  = 'http://example.test/';

		ob_start();
		include GEOB_DIR . 'templates/blocked.php';
		$html = (string) ob_get_clean();

		$this->assertStringNotContainsString( '<script>alert(1)</script>', $html );
		$this->assertStringContainsString( '&lt;script&gt;alert(1)&lt;/script&gt;', $html );
		$this->assertStringNotContainsString( '<b>Site</b>', $html );
		$this->assertStringContainsString( 'lang="pl-PL"', $html );
	}

	/**
	 * Runs a PHP snippet in a child process to survive exit calls.
	 *
	 * @param string $body PHP body executed after the test bootstrap.
	 *
	 * @return array{output: string, state: array<string, mixed>}
	 */
	private function runChild( string $body ): array {
		$script = sys_get_temp_dir() . '/geob-responder-' . bin2hex( random_bytes( 6 ) ) . '.php';
		$state  = $script . '.json';

		$code = "<?php\n"
			. "require \$argv[1] . '/tests/bootstrap.php';\n"
			. "\$state_file = \$argv[2];\n"
			. "register_shutdown_function( static function () use ( \$state_file ): void {\n"
			. "  file_put_contents( \$state_file, json_encode( array(\n"
			. "    'redirect' => \$GLOBALS['geob_test_redirect'] ?? null,\n"
			. "    'status' => \$GLOBALS['geob_test_status_header'] ?? null,\n"
			. "    'nocache' => ! empty( \$GLOBALS['geob_test_nocache_headers'] ),\n"
			. "    'actions' => \$GLOBALS['geob_test_actions'] ?? array(),\n"
			. "  ) ) );\n"
			. "} );\n"
			. $body . "\n";

		file_put_contents( $script, $code );

		$command = escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $script ) . ' ' . escapeshellarg( GEOB_DIR ) . ' ' . escapeshellarg( $state ) . ' 2>&1';
		$output  = array();
		$status  = 0;
		exec( $command, $output, $status );

		$raw   = is_file( $state ) ? (string) file_get_contents( $state ) : '';
		$data  = json_decode( $raw, true );
		unlink( $script );

		if ( is_file( $state ) ) {
			unlink( $state );
		}

		$this->assertSame( 0, $status, implode( "\n", $output ) );
		$this->assertIsArray( $data, implode( "\n", $output ) );

		return array(
			'output' => implode( "\n", $output ),
			'state'  => $data,
		);
	}
}
