<?php
/**
 * WP-CLI commands for Geo Block.
 *
 * @package GeoBlock
 */

declare( strict_types = 1 );

namespace GeoBlock\Cli;

use GeoBlock\Geo\ClientIp;
use GeoBlock\Geo\DatabaseLocator;
use GeoBlock\Geo\DatabaseStatus;
use GeoBlock\Geo\MaxMindResolver;
use GeoBlock\Http\BypassChecker;
use GeoBlock\Http\IpMatcher;
use GeoBlock\Log\LogRepository;
use GeoBlock\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Provides `wp geob status|lookup|db-check|clear-log|bypass`.
 */
final class Command {

	/**
	 * Registers the command when running under WP-CLI.
	 *
	 * @return void
	 */
	public static function register(): void {
		if ( defined( 'WP_CLI' ) && constant( 'WP_CLI' ) && class_exists( '\WP_CLI' ) ) {
			\WP_CLI::add_command( 'geob', self::class );
			\WP_CLI::add_command( 'geob db-check', array( self::class, 'db_check' ) );
			\WP_CLI::add_command( 'geob clear-log', array( self::class, 'clear_log' ) );
		}
	}

	/**
	 * Prints the current plugin status.
	 *
	 * @return void
	 */
	public function status(): void {
		$status     = DatabaseStatus::inspect();
		$age        = $status->ageDays();
		$areas      = array();
		$defaults   = Settings::defaults();
		$area_names = isset( $defaults['areas'] ) && is_array( $defaults['areas'] ) ? array_keys( $defaults['areas'] ) : array();

		foreach ( $area_names as $area ) {
			if ( Settings::area( (string) $area ) ) {
				$areas[] = (string) $area;
			}
		}

		$rows = array(
			array(
				'label' => __( 'Enabled', 'geo-block' ),
				'value' => Settings::enabled() ? __( 'yes', 'geo-block' ) : __( 'no', 'geo-block' ),
			),
			array(
				'label' => __( 'Mode', 'geo-block' ),
				'value' => Settings::mode(),
			),
			array(
				'label' => __( 'Countries', 'geo-block' ),
				'value' => (string) count( Settings::countries() ),
			),
			array(
				'label' => __( 'Protected areas', 'geo-block' ),
				'value' => empty( $areas ) ? __( 'none', 'geo-block' ) : implode( ', ', $areas ),
			),
			array(
				'label' => __( 'Fail mode', 'geo-block' ),
				'value' => Settings::failMode(),
			),
			array(
				'label' => __( 'Search bot bypass', 'geo-block' ),
				'value' => Settings::searchBots() ? __( 'enabled', 'geo-block' ) : __( 'disabled', 'geo-block' ),
			),
			array(
				'label' => __( 'Database path', 'geo-block' ),
				'value' => $status->path,
			),
			array(
				'label' => __( 'Database age (days)', 'geo-block' ),
				'value' => null === $age ? __( 'n/a', 'geo-block' ) : (string) $age,
			),
			array(
				'label' => __( 'Database fresh', 'geo-block' ),
				'value' => $status->isFresh() ? __( 'yes', 'geo-block' ) : __( 'no', 'geo-block' ),
			),
			array(
				'label' => __( 'Vendor', 'geo-block' ),
				'value' => is_readable( GEOB_DIR . 'vendor/autoload.php' ) ? __( 'present', 'geo-block' ) : __( 'missing', 'geo-block' ),
			),
			array(
				'label' => __( 'Log entries', 'geo-block' ),
				'value' => (string) LogRepository::count(),
			),
		);

		\WP_CLI\Utils\format_items( 'table', $rows, array( 'label', 'value' ) );
	}

	/**
	 * Resolves the country for an IP address.
	 *
	 * ## OPTIONS
	 *
	 * <ip>
	 * : IP address to look up.
	 *
	 * @param array<int, string>   $args       Positional arguments.
	 * @param array<string, mixed> $assoc_args Associative arguments.
	 *
	 * @return void
	 */
	public function lookup( array $args = array(), array $assoc_args = array() ): void {
		unset( $assoc_args );

		$raw = isset( $args[0] ) ? (string) $args[0] : '';
		$ip  = IpMatcher::normalize( $raw );

		if ( null === $ip ) {
			\WP_CLI::error( __( 'Provide a valid IP address: wp geob lookup <ip>', 'geo-block' ) );

			return;
		}

		if ( ClientIp::isPrivate( $ip ) ) {
			\WP_CLI::warning( __( 'This is a private or reserved IP address.', 'geo-block' ) );
		}

		$resolver = new MaxMindResolver();
		$country  = $resolver->resolve( $ip );

		if ( null === $country ) {
			\WP_CLI::error(
				sprintf(
					/* translators: %s: resolver error code. */
					__( 'Could not resolve country: %s', 'geo-block' ),
					$resolver->lastError() ?? 'unknown'
				)
			);

			return;
		}

		\WP_CLI::success( sprintf( '%s: %s', $ip, $country ) );
	}

	/**
	 * Validates the configured GeoLite2 database.
	 *
	 * ## OPTIONS
	 *
	 * @param array<int, string>   $args       Positional arguments.
	 * @param array<string, mixed> $assoc_args Associative arguments.
	 *
	 * @return void
	 */
	public function db_check( array $args = array(), array $assoc_args = array() ): void {
		unset( $args, $assoc_args );

		$path     = Settings::dbPath();
		$problems = array();
		$status   = DatabaseStatus::inspect( $path );

		\WP_CLI::line( sprintf( '%s: %s', __( 'Database path', 'geo-block' ), $path ) );
		\WP_CLI::line( sprintf( '%s: %s', __( 'Exists', 'geo-block' ), $status->exists ? __( 'yes', 'geo-block' ) : __( 'no', 'geo-block' ) ) );
		\WP_CLI::line( sprintf( '%s: %s', __( 'Readable', 'geo-block' ), $status->readable ? __( 'yes', 'geo-block' ) : __( 'no', 'geo-block' ) ) );

		if ( '' === $path ) {
			$problems[] = __( 'Database path is empty.', 'geo-block' );
		} elseif ( ! $status->exists ) {
			$problems[] = __( 'Database file is missing.', 'geo-block' );
		} elseif ( ! $status->readable ) {
			$problems[] = __( 'Database file is unreadable.', 'geo-block' );
		} elseif ( ! DatabaseLocator::isAllowedPath( $path ) ) {
			$problems[] = __( 'Database path is outside uploads or has an invalid extension.', 'geo-block' );
		} else {
			$age = $status->ageDays();
			\WP_CLI::line( sprintf( '%s: %s', __( 'Age (days)', 'geo-block' ), null === $age ? 'n/a' : (string) $age ) );
			\WP_CLI::line( sprintf( '%s: %s', __( 'Fresh', 'geo-block' ), $status->isFresh() ? __( 'yes', 'geo-block' ) : __( 'no', 'geo-block' ) ) );

			if ( null !== $age && $age > 30 ) {
				\WP_CLI::warning( __( 'The database is older than 30 days; replace the .mmdb file.', 'geo-block' ) );
			}

			$resolver = new MaxMindResolver();
			$country  = $resolver->resolve( '8.8.8.8' );

			if ( null === $country ) {
				$problems[] = sprintf(
					/* translators: %s: resolver error code. */
					__( 'Test lookup failed: %s', 'geo-block' ),
					$resolver->lastError() ?? 'unknown'
				);
			} else {
				\WP_CLI::line( sprintf( '%s: %s', __( 'Test lookup 8.8.8.8', 'geo-block' ), $country ) );
			}
		}

		if ( ! empty( $problems ) ) {
			\WP_CLI::error( implode( '; ', $problems ) );

			return;
		}

		\WP_CLI::success( __( 'Database check passed.', 'geo-block' ) );
	}

	/**
	 * Clears the block log.
	 *
	 * ## OPTIONS
	 *
	 * [--older-than=<days>]
	 * : Delete only entries older than the given number of days.
	 *
	 * @param array<int, string>   $args       Positional arguments.
	 * @param array<string, mixed> $assoc_args Associative arguments.
	 *
	 * @return void
	 */
	public function clear_log( array $args = array(), array $assoc_args = array() ): void {
		unset( $args );

		\WP_CLI::confirm( __( 'Are you sure you want to clear the log?', 'geo-block' ), $assoc_args );

		if ( isset( $assoc_args['older-than'] ) ) {
			$days = absint( $assoc_args['older-than'] );

			if ( $days > 0 ) {
				$deleted = LogRepository::deleteOlderThan( $days );
				\WP_CLI::success(
					sprintf(
						/* translators: %d: number of deleted entries. */
						__( 'Deleted %d log entries.', 'geo-block' ),
						$deleted
					)
				);

				return;
			}
		}

		LogRepository::truncate();
		\WP_CLI::success( __( 'Log cleared.', 'geo-block' ) );
	}

	/**
	 * Checks whether an IP address bypasses the geographic rule.
	 *
	 * ## OPTIONS
	 *
	 * <ip>
	 * : IP address to check.
	 *
	 * @param array<int, string>   $args       Positional arguments.
	 * @param array<string, mixed> $assoc_args Associative arguments.
	 *
	 * @return void
	 */
	public function bypass( array $args = array(), array $assoc_args = array() ): void {
		unset( $assoc_args );

		$raw = isset( $args[0] ) ? (string) $args[0] : '';
		$ip  = IpMatcher::normalize( $raw );

		if ( null === $ip ) {
			\WP_CLI::error( __( 'Provide a valid IP address: wp geob bypass <ip>', 'geo-block' ) );

			return;
		}

		$bypass = BypassChecker::shouldBypass(
			$ip,
			'cli',
			array(
				'user_agent' => '',
				'logged_in'  => false,
				'can_bypass' => false,
			)
		);

		\WP_CLI::line(
			sprintf(
				'%s: %s',
				$ip,
				$bypass ? __( 'bypass', 'geo-block' ) : __( 'not bypassed', 'geo-block' )
			)
		);
	}
}
