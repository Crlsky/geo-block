<?php
/**
 * Database status unit tests.
 *
 * @package GeoBlock
 */

declare( strict_types = 1 );

namespace GeoBlock\Tests\Unit;

use GeoBlock\Geo\DatabaseStatus;
use GeoBlock\Settings\Settings;
use PHPUnit\Framework\TestCase;

/**
 * Covers filesystem facts reported for the GeoLite2 database.
 */
final class DatabaseStatusTest extends TestCase {

	/**
	 * Temporary file path used as a fake database.
	 *
	 * @var string
	 */
	private string $path = '';

	/**
	 * Creates a temporary file and resets options.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		geob_test_reset_options();
		Settings::flushCache();

		$path = tempnam( sys_get_temp_dir(), 'geob' );

		$this->path = false === $path ? '' : $path;
	}

	/**
	 * Removes the temporary file.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		if ( '' !== $this->path && is_file( $this->path ) ) {
			unlink( $this->path );
		}
	}

	/**
	 * A missing file reports nothing but its path.
	 *
	 * @return void
	 */
	public function test_missing_file(): void {
		$status = DatabaseStatus::inspect( '/nonexistent/GeoLite2-Country.mmdb' );

		$this->assertFalse( $status->exists );
		$this->assertFalse( $status->readable );
		$this->assertSame( 0, $status->size );
		$this->assertNull( $status->ageDays() );
		$this->assertFalse( $status->isFresh() );
	}

	/**
	 * An existing file reports size and age.
	 *
	 * @return void
	 */
	public function test_existing_file(): void {
		file_put_contents( $this->path, 'abc' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents

		$status = DatabaseStatus::inspect( $this->path );

		$this->assertTrue( $status->exists );
		$this->assertTrue( $status->readable );
		$this->assertSame( 3, $status->size );
		$this->assertSame( 0, $status->ageDays() );
		$this->assertTrue( $status->isFresh() );
	}

	/**
	 * An old file is reported as stale but stays usable.
	 *
	 * @return void
	 */
	public function test_stale_file(): void {
		file_put_contents( $this->path, 'abc' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		touch( $this->path, time() - ( 40 * 86400 ) );

		$status = DatabaseStatus::inspect( $this->path );

		$this->assertSame( 40, $status->ageDays() );
		$this->assertFalse( $status->isFresh() );
		$this->assertTrue( $status->isFresh( 60 ) );
	}

	/**
	 * An unreadable file reports readable as false.
	 *
	 * Skipped when the test runner runs as root and can read anything.
	 *
	 * @return void
	 */
	public function test_unreadable_file(): void {
		file_put_contents( $this->path, 'abc' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		chmod( $this->path, 0000 );

		if ( is_readable( $this->path ) ) {
			chmod( $this->path, 0600 );
			$this->markTestSkipped( 'Cannot make a file unreadable (running as root).' );
		}

		$status = DatabaseStatus::inspect( $this->path );
		chmod( $this->path, 0600 );

		$this->assertTrue( $status->exists );
		$this->assertFalse( $status->readable );
	}

	/**
	 * Without an explicit path the configured database path is inspected.
	 *
	 * @return void
	 */
	public function test_inspect_uses_configured_path(): void {
		update_option( Settings::OPTION, array( 'db_path' => '/tmp/geob-missing.mmdb' ) );
		Settings::flushCache();

		$status = DatabaseStatus::inspect();

		$this->assertSame( '/tmp/geob-missing.mmdb', $status->path );
		$this->assertFalse( $status->exists );
	}
}
