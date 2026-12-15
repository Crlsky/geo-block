<?php
/**
 * Admin notice unit tests.
 *
 * @package GeoBlock
 */

declare( strict_types = 1 );

namespace GeoBlock\Tests\Unit;

use GeoBlock\Admin\AdminNotice;
use GeoBlock\Settings\Settings;
use PHPUnit\Framework\TestCase;

/**
 * Covers notice severity, dismissibility and configuration warnings.
 */
final class AdminNoticeTest extends TestCase {

	/**
	 * Temporary root directory.
	 *
	 * @var string
	 */
	private string $root = '';

	/**
	 * Temporary uploads directory.
	 *
	 * @var string
	 */
	private string $uploads = '';

	/**
	 * Resets options and creates a temporary uploads tree.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		geob_test_reset_options();
		Settings::flushCache();
		$GLOBALS['geob_test_filters'] = array();
		$GLOBALS['geob_test_can']     = array( 'manage_options' => true );

		$this->root    = sys_get_temp_dir() . '/geob-notice-' . bin2hex( random_bytes( 6 ) );
		$this->uploads = $this->root . '/uploads';
		mkdir( $this->uploads . '/geo-block', 0777, true );

		$GLOBALS['geob_test_upload_dir'] = array(
			'basedir' => $this->uploads,
			'baseurl' => 'http://example.test/uploads',
		);
	}

	/**
	 * Cleans globals and temporary files.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		unset( $GLOBALS['geob_test_upload_dir'], $GLOBALS['geob_test_can'] );
		$GLOBALS['geob_test_filters'] = array();
		$this->removeDir( $this->root );
	}

	/**
	 * Users without manage_options see nothing.
	 *
	 * @return void
	 */
	public function test_requires_manage_options(): void {
		$GLOBALS['geob_test_can'] = array();

		$this->assertSame( '', $this->render() );
	}

	/**
	 * Missing database renders a non dismissible critical notice with a link.
	 *
	 * @return void
	 */
	public function test_missing_database_critical_notice(): void {
		update_option(
			Settings::OPTION,
			array(
				'areas'   => array( 'login' => false ),
				'bypass'  => array( 'trusted_ips' => array( '203.0.113.10' ) ),
				'fail_mode' => 'open',
			)
		);
		Settings::flushCache();

		$html = $this->render();

		$this->assertStringContainsString( 'notice-error', $html );
		$this->assertStringContainsString( 'GeoLite2 database is missing or unreadable', $html );
		$this->assertStringContainsString( 'GeoLite2-Country.mmdb', $html );
		$this->assertStringContainsString( 'options-general.php?page=geo-block', $html );
		$this->assertStringNotContainsString( 'is-dismissible', $html );
		$this->assertStringNotContainsString( 'fail mode is closed', $html );
	}

	/**
	 * Fail closed with a missing database adds the outage notice.
	 *
	 * @return void
	 */
	public function test_fail_closed_missing_database_notice(): void {
		update_option(
			Settings::OPTION,
			array(
				'areas'     => array( 'login' => false ),
				'bypass'    => array( 'trusted_ips' => array( '203.0.113.10' ) ),
				'fail_mode' => 'closed',
			)
		);
		Settings::flushCache();

		$html = $this->render();

		$this->assertStringContainsString( 'fail mode is closed', $html );
		$this->assertStringContainsString( 'every visitor outside the bypass rules is blocked', $html );
	}

	/**
	 * A database older than 30 days renders a dismissible warning.
	 *
	 * @return void
	 */
	public function test_old_database_warning(): void {
		$file = $this->uploads . '/geo-block/GeoLite2-Country.mmdb';
		file_put_contents( $file, 'fixture' );
		touch( $file, time() - ( 40 * 86400 ) );

		update_option(
			Settings::OPTION,
			array(
				'areas'  => array( 'login' => false ),
				'bypass' => array( 'trusted_ips' => array( '203.0.113.10' ) ),
			)
		);
		Settings::flushCache();

		$html = $this->render();

		$this->assertStringContainsString( 'notice-warning', $html );
		$this->assertStringContainsString( 'is-dismissible', $html );
		$this->assertStringContainsString( 'days old', $html );
		$this->assertStringContainsString( gmdate( 'Y-m-d', time() - ( 40 * 86400 ) ), $html );
	}

	/**
	 * The login risk warning appears only with login on and no trusted IPs.
	 *
	 * @return void
	 */
	public function test_login_risk_warning(): void {
		$file = $this->uploads . '/geo-block/GeoLite2-Country.mmdb';
		file_put_contents( $file, 'fixture' );
		Settings::flushCache();

		$html = $this->render();
		$this->assertStringContainsString( 'trusted IP list is empty', $html );

		update_option( Settings::OPTION, array( 'bypass' => array( 'trusted_ips' => array( '203.0.113.10' ) ) ) );
		Settings::flushCache();
		$this->assertStringNotContainsString( 'trusted IP list is empty', $this->render() );

		update_option(
			Settings::OPTION,
			array(
				'areas'  => array( 'login' => false ),
				'bypass' => array( 'trusted_ips' => array() ),
			)
		);
		Settings::flushCache();
		$this->assertStringNotContainsString( 'trusted IP list is empty', $this->render() );
	}

	/**
	 * Missing Composer vendor renders the critical dependency notice.
	 *
	 * @return void
	 */
	public function test_missing_vendor_notice_in_child_process(): void {
		$script = sys_get_temp_dir() . '/geob-notice-child-' . bin2hex( random_bytes( 6 ) ) . '.php';
		$fake   = $this->root . '/fake-plugin';
		mkdir( $fake, 0777, true );

		$code = "<?php\n"
			. "define( 'ABSPATH', \$argv[1] . '/' );\n"
			. "define( 'GEOB_VERSION', '0.1.0' );\n"
			. "define( 'GEOB_FILE', \$argv[1] . '/geo-block.php' );\n"
			. "define( 'GEOB_DIR', \$argv[2] . '/' );\n"
			. "define( 'GEOB_URL', 'http://example.test/' );\n"
			. "require \$argv[1] . '/tests/stubs/wp-functions.php';\n"
			. "require \$argv[1] . '/tests/stubs/wp-admin.php';\n"
			. "\$plugin = \$argv[1];\n"
			. "spl_autoload_register( static function ( string \$class ) use ( \$plugin ): void {\n"
			. "  \$prefix = 'GeoBlock\\\\';\n"
			. "  if ( ! str_starts_with( \$class, \$prefix ) ) { return; }\n"
			. "  \$path = \$plugin . '/src/' . str_replace( '\\\\', '/', substr( \$class, strlen( \$prefix ) ) ) . '.php';\n"
			. "  if ( is_readable( \$path ) ) { require_once \$path; }\n"
			. "} );\n"
			. "\\GeoBlock\\Admin\\AdminNotice::render();\n";

		file_put_contents( $script, $code );

		$command = escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $script ) . ' ' . escapeshellarg( GEOB_DIR ) . ' ' . escapeshellarg( $fake ) . ' 2>&1';
		$output  = array();
		$status  = 0;
		exec( $command, $output, $status );
		unlink( $script );

		$html = implode( "\n", $output );

		$this->assertSame( 0, $status, $html );
		$this->assertStringContainsString( 'Composer dependencies are missing', $html );
	}

	/**
	 * Captures rendered notices.
	 *
	 * @return string
	 */
	private function render(): string {
		ob_start();
		AdminNotice::render();

		return (string) ob_get_clean();
	}

	/**
	 * Removes a file or directory tree.
	 *
	 * @param string $path Path to remove.
	 *
	 * @return void
	 */
	private function removeDir( string $path ): void {
		if ( is_link( $path ) || is_file( $path ) ) {
			unlink( $path );

			return;
		}

		if ( ! is_dir( $path ) ) {
			return;
		}

		foreach ( (array) scandir( $path ) as $entry ) {
			if ( '.' === $entry || '..' === $entry ) {
				continue;
			}

			$this->removeDir( $path . '/' . $entry );
		}

		rmdir( $path );
	}
}
