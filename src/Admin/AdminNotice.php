<?php
/**
 * Admin notices for missing prerequisites and risky configuration.
 *
 * @package GeoBlock
 */

declare( strict_types = 1 );

namespace GeoBlock\Admin;

use GeoBlock\Geo\DatabaseStatus;
use GeoBlock\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Renders critical and warning notices on every admin screen.
 *
 * Critical notices (missing vendor, missing database, fail-closed without a
 * database) are never dismissible so an outage cannot be hidden by a click.
 */
final class AdminNotice {

	/**
	 * Registers admin notice hooks.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'admin_notices', array( self::class, 'render' ) );
		add_action( 'network_admin_notices', array( self::class, 'render' ) );
	}

	/**
	 * Renders the notices for users who can manage the plugin.
	 *
	 * @return void
	 */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings_url = admin_url( 'options-general.php?page=' . SettingsPage::SLUG );

		if ( ! is_readable( GEOB_DIR . 'vendor/autoload.php' ) ) {
			self::notice(
				'error',
				__( 'Geo Block: the Composer dependencies are missing. Run composer install in the plugin directory.', 'geo-block' ),
				false
			);
		}

		$status = DatabaseStatus::inspect();

		if ( ! $status->exists || ! $status->readable ) {
			self::notice(
				'error',
				sprintf(
					/* translators: %s: configured database path. */
					__( 'Geo Block: the GeoLite2 database is missing or unreadable at %s. Upload GeoLite2-Country.mmdb to that path.', 'geo-block' ),
					$status->path
				),
				false,
				$settings_url
			);

			if ( 'closed' === Settings::failMode() ) {
				self::notice(
					'error',
					__( 'Geo Block: fail mode is closed and the GeoLite2 database is missing or unreadable: every visitor outside the bypass rules is blocked.', 'geo-block' ),
					false
				);
			}
		} else {
			$age = $status->ageDays();

			if ( null !== $age && $age > 30 ) {
				self::notice(
					'warning',
					sprintf(
						/* translators: 1: database age in days, 2: file modification date. */
						__( 'Geo Block: the GeoLite2 database is %1$d days old (last modified %2$s). Replace the .mmdb file to keep country data accurate.', 'geo-block' ),
						$age,
						gmdate( 'Y-m-d', $status->modified_at )
					),
					true,
					$settings_url
				);
			}
		}

		if ( Settings::area( 'login' ) && array() === Settings::trustedIps() ) {
			self::notice(
				'warning',
				__( 'Geo Block: the login area is protected but the trusted IP list is empty. Staff working abroad may be unable to log in; add their IP addresses to the trusted list.', 'geo-block' ),
				true,
				$settings_url
			);
		}
	}

	/**
	 * Prints a single notice container.
	 *
	 * @param string      $type        Either error or warning.
	 * @param string      $message     Escaped message text.
	 * @param bool        $dismissible Whether WordPress may render a dismiss button.
	 * @param string|null $link_url    Optional settings link.
	 *
	 * @return void
	 */
	private static function notice( string $type, string $message, bool $dismissible, ?string $link_url = null ): void {
		$classes = 'notice notice-' . $type . ( $dismissible ? ' is-dismissible' : '' );
		?>
		<div class="<?php echo esc_attr( $classes ); ?>">
			<p>
				<?php echo esc_html( $message ); ?>
				<?php if ( null !== $link_url ) : ?>
					<a href="<?php echo esc_url( $link_url ); ?>"><?php echo esc_html__( 'Open settings', 'geo-block' ); ?></a>
				<?php endif; ?>
			</p>
		</div>
		<?php
	}
}
