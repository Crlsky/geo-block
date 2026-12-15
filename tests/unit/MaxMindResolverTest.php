<?php
/**
 * MaxMind resolver unit tests.
 *
 * @package GeoBlock
 */

declare( strict_types = 1 );

namespace GeoBlock\Tests\Unit;

use GeoBlock\Geo\DatabaseLocator;
use GeoBlock\Geo\MaxMindResolver;
use GeoBlock\Settings\Settings;
use PHPUnit\Framework\TestCase;

/**
 * Covers graceful failures, the country filter and real database lookups.
 */
final class MaxMindResolverTest extends TestCase {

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

		$this->root    = sys_get_temp_dir() . '/geob-resolver-' . bin2hex( random_bytes( 6 ) );
		$this->uploads = $this->root . '/uploads';

		mkdir( $this->uploads . '/geo-block', 0777, true );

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
	 * Private addresses are rejected without touching the reader.
	 *
	 * @return void
	 */
	public function test_private_ip_is_reported_without_exception(): void {
		$resolver = new MaxMindResolver();

		$this->assertNull( $resolver->resolve( '192.168.1.1' ) );
		$this->assertSame( 'private_ip', $resolver->lastError() );

		$this->assertNull( $resolver->resolve( '::1' ) );
		$this->assertSame( 'private_ip', $resolver->lastError() );
	}

	/**
	 * Malformed input is rejected.
	 *
	 * @return void
	 */
	public function test_invalid_ip_returns_null(): void {
		$resolver = new MaxMindResolver();

		$this->assertNull( $resolver->resolve( 'not-an-ip' ) );
		$this->assertSame( 'invalid_ip', $resolver->lastError() );
	}

	/**
	 * A missing database reports db_missing instead of raising a fatal.
	 *
	 * @return void
	 */
	public function test_missing_database_reports_db_missing(): void {
		$resolver = new MaxMindResolver();

		$this->assertNull( $resolver->resolve( '8.8.8.8' ) );
		$this->assertSame( 'db_missing', $resolver->lastError() );
	}

	/**
	 * A corrupt database reports db_corrupt instead of raising a fatal.
	 *
	 * @return void
	 */
	public function test_corrupt_database_reports_db_corrupt(): void {
		$path = $this->uploads . '/geo-block/GeoLite2-Country.mmdb';
		file_put_contents( $path, 'echo x > test.mmdb' );

		$resolver = new MaxMindResolver();

		$this->assertNull( $resolver->resolve( '8.8.8.8' ) );
		$this->assertSame( 'db_corrupt', $resolver->lastError() );
	}

	/**
	 * The geob_resolved_country filter can supply a country without a database.
	 *
	 * @return void
	 */
	public function test_filter_overrides_missing_database_and_private_ip(): void {
		$GLOBALS['geob_test_filters']['geob_resolved_country'][] = static function ( ?string $country, string $ip ): string {
			unset( $country );

			return 'de';
		};

		$resolver = new MaxMindResolver();

		$this->assertSame( 'DE', $resolver->resolve( '192.168.1.1' ) );
		$this->assertNull( $resolver->lastError() );

		$resolver = new MaxMindResolver();

		$this->assertSame( 'DE', $resolver->resolve( '8.8.8.8' ) );
		$this->assertNull( $resolver->lastError() );
	}

	/**
	 * The filter can also force an unknown country.
	 *
	 * @return void
	 */
	public function test_filter_can_force_null(): void {
		$GLOBALS['geob_test_filters']['geob_resolved_country'][] = static fn (): string => 'PL';
		$GLOBALS['geob_test_filters']['geob_resolved_country'][] = static fn (): ?string => null;

		$resolver = new MaxMindResolver();

		$this->assertNull( $resolver->resolve( '127.0.0.1' ) );
	}

	/**
	 * Repeated lookups for the same IP reuse the memoised result.
	 *
	 * @return void
	 */
	public function test_result_is_memoised_per_ip(): void {
		$calls = 0;

		$GLOBALS['geob_test_filters']['geob_resolved_country'][] = static function ( ?string $country, string $ip ) use ( &$calls ): string {
			unset( $country, $ip );
			++$calls;

			return 'DE';
		};

		$resolver = new MaxMindResolver();

		$this->assertSame( 'DE', $resolver->resolve( '8.8.8.8' ) );
		$this->assertSame( 'DE', $resolver->resolve( '8.8.8.8' ) );
		$this->assertSame( 1, $calls );
	}

	/**
	 * Without the Composer vendor directory the resolver fails softly.
	 *
	 * Runs in a separate PHP process without vendor/autoload.php so the
	 * GeoIp2 classes really do not exist.
	 *
	 * @return void
	 */
	public function test_missing_vendor_reports_vendor_missing(): void {
		$script = sys_get_temp_dir() . '/geob-child-' . bin2hex( random_bytes( 6 ) ) . '.php';

		$code = <<<'PHP'
<?php
declare(strict_types=1);
define('ABSPATH', __DIR__ . '/');
require $argv[1] . '/tests/stubs/wp-functions.php';
$plugin = $argv[1];
spl_autoload_register(static function (string $class) use ($plugin): void {
	$prefix = 'GeoBlock\\';
	if (!str_starts_with($class, $prefix)) {
		return;
	}
	$path = $plugin . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
	if (is_readable($path)) {
		require_once $path;
	}
});
$resolver = new \GeoBlock\Geo\MaxMindResolver();
$first = $resolver->resolve('8.8.8.8');
$firstError = $resolver->lastError();
$GLOBALS['geob_test_filters']['geob_resolved_country'][] = static fn (?string $c, string $ip): string => 'PL';
$resolver = new \GeoBlock\Geo\MaxMindResolver();
$second = $resolver->resolve('8.8.8.8');
echo json_encode(array(
	'country' => $first,
	'error' => $firstError,
	'vendor' => class_exists('GeoIp2\\Database\\Reader'),
	'filtered' => $second,
));
PHP;

		file_put_contents( $script, $code );

		$command = escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $script ) . ' ' . escapeshellarg( GEOB_DIR ) . ' 2>&1';
		$output  = array();
		$status  = 0;
		exec( $command, $output, $status );
		unlink( $script );

		$raw  = trim( implode( "\n", $output ) );
		$data = json_decode( $raw, true );

		$this->assertSame( 0, $status, $raw );
		$this->assertIsArray( $data, $raw );
		$this->assertFalse( $data['vendor'], $raw );
		$this->assertNull( $data['country'], $raw );
		$this->assertSame( 'vendor_missing', $data['error'], $raw );
		$this->assertSame( 'PL', $data['filtered'], $raw );
	}

	/**
	 * A real GeoLite2 database resolves a public address.
	 *
	 * Skipped when the optional local fixture is not present.
	 *
	 * @return void
	 */
	public function test_real_database_lookup(): void {
		$source = GEOB_DIR . 'db/GeoLite2-Country.mmdb';

		if ( ! is_file( $source ) ) {
			$this->markTestSkipped( 'Optional GeoLite2 fixture db/GeoLite2-Country.mmdb is not present.' );
		}

		$target = $this->uploads . '/geo-block/GeoLite2-Country.mmdb';
		copy( $source, $target );
		Settings::flushCache();

		$resolver = new MaxMindResolver();

		$this->assertSame( 'US', $resolver->resolve( '8.8.8.8' ) );
		$this->assertNull( $resolver->lastError() );
		$this->assertTrue( DatabaseLocator::isAllowedPath( $target ) );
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
