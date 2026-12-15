<?php
/**
 * Database locator unit tests.
 *
 * @package GeoBlock
 */

declare( strict_types = 1 );

namespace GeoBlock\Tests\Unit;

use GeoBlock\Geo\DatabaseLocator;
use GeoBlock\Settings\Settings;
use PHPUnit\Framework\TestCase;

/**
 * Covers path resolution, containment checks and directory protection.
 */
final class DatabaseLocatorTest extends TestCase {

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
	 * Creates a temporary uploads tree and resets settings.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		geob_test_reset_options();
		Settings::flushCache();
		$GLOBALS['geob_test_filters'] = array();

		$this->root    = sys_get_temp_dir() . '/geob-locator-' . bin2hex( random_bytes( 6 ) );
		$this->uploads = $this->root . '/uploads';

		mkdir( $this->uploads, 0777, true );

		$GLOBALS['geob_test_upload_dir'] = array(
			'basedir' => $this->uploads,
			'baseurl' => 'http://example.test/uploads',
		);
	}

	/**
	 * Cleans the temporary tree and globals.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		unset( $GLOBALS['geob_test_upload_dir'] );
		$this->removeDir( $this->root );
		geob_test_reset_options();
		Settings::flushCache();
		$GLOBALS['geob_test_filters'] = array();
	}

	/**
	 * The default location below uploads is used when nothing is configured.
	 *
	 * @return void
	 */
	public function test_resolve_default_path(): void {
		$this->assertSame(
			$this->uploads . '/geo-block/GeoLite2-Country.mmdb',
			DatabaseLocator::resolve()
		);
	}

	/**
	 * A configured .mmdb path inside uploads wins over the default.
	 *
	 * @return void
	 */
	public function test_resolve_uses_configured_path_inside_uploads(): void {
		$custom = $this->uploads . '/geo-block/custom.mmdb';

		update_option( Settings::OPTION, array( 'db_path' => $custom ) );
		Settings::flushCache();

		$this->assertSame( $custom, DatabaseLocator::resolve() );
	}

	/**
	 * Paths outside uploads fall back to the default location.
	 *
	 * @return void
	 */
	public function test_resolve_rejects_paths_outside_uploads(): void {
		$default = $this->uploads . '/geo-block/GeoLite2-Country.mmdb';

		foreach ( array( '/tmp/GeoLite2-Country.mmdb', $this->uploads . '/../evil.mmdb', $this->uploads . '/file.php' ) as $path ) {
			update_option( Settings::OPTION, array( 'db_path' => $path ) );
			Settings::flushCache();

			$this->assertSame( $default, DatabaseLocator::resolve(), $path );
		}
	}

	/**
	 * Without an uploads directory there is no resolvable path.
	 *
	 * @return void
	 */
	public function test_resolve_returns_null_without_uploads(): void {
		$GLOBALS['geob_test_upload_dir'] = array(
			'basedir' => '',
			'baseurl' => '',
		);
		Settings::flushCache();

		$this->assertNull( DatabaseLocator::resolve() );
	}

	/**
	 * An existing .mmdb file inside uploads is allowed.
	 *
	 * @return void
	 */
	public function test_is_allowed_path_accepts_mmdb_inside_uploads(): void {
		$directory = $this->uploads . '/geo-block';
		mkdir( $directory, 0777, true );
		$file = $directory . '/GeoLite2-Country.mmdb';
		file_put_contents( $file, 'fixture' );

		$this->assertTrue( DatabaseLocator::isAllowedPath( $file ) );
	}

	/**
	 * External files, other extensions, traversal and missing files are rejected.
	 *
	 * @return void
	 */
	public function test_is_allowed_path_rejects_invalid_paths(): void {
		$directory = $this->uploads . '/geo-block';
		mkdir( $directory, 0777, true );
		$file = $directory . '/GeoLite2-Country.mmdb';
		file_put_contents( $file, 'fixture' );

		$this->assertFalse( DatabaseLocator::isAllowedPath( '/etc/passwd' ) );
		$this->assertFalse( DatabaseLocator::isAllowedPath( $this->uploads . '/shell.php' ) );
		$this->assertFalse( DatabaseLocator::isAllowedPath( $this->uploads . '/geo-block/missing.mmdb' ) );
		$this->assertFalse( DatabaseLocator::isAllowedPath( $this->uploads . '/geo-block/../geo-block/GeoLite2-Country.mmdb' ) );
		$this->assertFalse( DatabaseLocator::isAllowedPath( '' ) );
	}

	/**
	 * A symlink inside uploads pointing outside is rejected.
	 *
	 * @return void
	 */
	public function test_is_allowed_path_rejects_symlink_outside_uploads(): void {
		$directory = $this->uploads . '/geo-block';
		mkdir( $directory, 0777, true );

		$outside = $this->root . '/outside.mmdb';
		file_put_contents( $outside, 'fixture' );

		$link = $directory . '/GeoLite2-Country.mmdb';

		if ( ! symlink( $outside, $link ) ) {
			$this->markTestSkipped( 'Symlinks are not supported in this environment.' );
		}

		$this->assertFalse( DatabaseLocator::isAllowedPath( $link ) );
	}

	/**
	 * ensureDirectory creates the guard files once and is idempotent.
	 *
	 * @return void
	 */
	public function test_ensure_directory_creates_protected_directory(): void {
		DatabaseLocator::ensureDirectory();
		DatabaseLocator::ensureDirectory();

		$directory = $this->uploads . '/geo-block';
		$htaccess  = $directory . '/.htaccess';
		$index     = $directory . '/index.php';

		$this->assertDirectoryExists( $directory );
		$this->assertFileExists( $htaccess );
		$this->assertFileExists( $index );

		$htaccess_contents = (string) file_get_contents( $htaccess );
		$index_contents    = (string) file_get_contents( $index );

		$this->assertStringContainsString( 'Require all denied', $htaccess_contents );
		$this->assertStringContainsString( 'Deny from all', $htaccess_contents );
		$this->assertStringContainsString( '<?php', $index_contents );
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
