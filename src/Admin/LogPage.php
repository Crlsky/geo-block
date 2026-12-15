<?php
/**
 * Admin log viewer.
 *
 * @package GeoBlock
 */

declare( strict_types = 1 );

namespace GeoBlock\Admin;

use GeoBlock\Geo\CountryList;
use GeoBlock\Log\LogRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Read-only block log screen under Tools, with a nonce protected clear action.
 */
final class LogPage {

	/**
	 * Page slug under Tools.
	 */
	public const SLUG = 'geo-block-log';

	/**
	 * Clear log action name.
	 */
	public const ACTION = 'geob_clear_log';

	/**
	 * Rows per page.
	 */
	private const PER_PAGE = 50;

	/**
	 * Registers admin hooks.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'addMenu' ) );
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handleClear' ) );
	}

	/**
	 * Registers the page under Tools.
	 *
	 * @return void
	 */
	public static function addMenu(): void {
		add_management_page(
			__( 'Geo Block log', 'geo-block' ),
			__( 'Geo Block log', 'geo-block' ),
			'manage_options',
			self::SLUG,
			array( self::class, 'render' )
		);
	}

	/**
	 * Clears the log after POST + nonce + capability checks.
	 *
	 * @return void
	 */
	public static function handleClear(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to clear the log.', 'geo-block' ), '', array( 'response' => 403 ) );
			return;
		}

		check_admin_referer( self::ACTION );

		LogRepository::truncate();

		wp_safe_redirect( admin_url( 'tools.php?page=' . self::SLUG . '&geob_cleared=1' ) );
		exit;
	}

	/**
	 * Renders the log table.
	 *
	 * @return void
	 */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to view the log.', 'geo-block' ), '', array( 'response' => 403 ) );
			return;
		}

		$paged = 1;

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only pagination parameter.
		if ( isset( $_GET['paged'] ) && is_string( $_GET['paged'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only pagination parameter.
			$paged = max( 1, absint( wp_unslash( $_GET['paged'] ) ) );
		}

		$total   = LogRepository::count();
		$pages   = max( 1, (int) ceil( $total / self::PER_PAGE ) );
		$paged   = min( $paged, $pages );
		$entries = LogRepository::latest( self::PER_PAGE, ( $paged - 1 ) * self::PER_PAGE );
		$by_code = LogRepository::countByCountry();

		$cleared = false;

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only confirmation flag.
		if ( isset( $_GET['geob_cleared'] ) && is_string( $_GET['geob_cleared'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only confirmation flag.
			$cleared = '1' === sanitize_text_field( wp_unslash( $_GET['geob_cleared'] ) );
		}
		?>
		<div class="wrap">
			<h1><?php echo esc_html__( 'Geo Block log', 'geo-block' ); ?></h1>

			<?php if ( $cleared ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php echo esc_html__( 'The log has been cleared.', 'geo-block' ); ?></p></div>
			<?php endif; ?>

			<p>
				<?php
				echo esc_html(
					sprintf(
						/* translators: %d: total number of log entries. */
						__( 'Total entries: %d', 'geo-block' ),
						$total
					)
				);
				?>
			</p>

			<?php if ( ! empty( $by_code ) ) : ?>
				<p>
					<?php
					$parts = array();

					foreach ( $by_code as $code => $count ) {
						$parts[] = sprintf( '%s (%s): %d', CountryList::name( (string) $code ), (string) $code, (int) $count );
					}

					echo esc_html( implode( ', ', $parts ) );
					?>
				</p>
			<?php endif; ?>

			<?php if ( empty( $entries ) ) : ?>
				<p><?php echo esc_html__( 'No blocked requests have been logged yet.', 'geo-block' ); ?></p>
			<?php else : ?>
				<table class="widefat striped">
					<thead>
						<tr>
							<th scope="col"><?php echo esc_html__( 'IP address', 'geo-block' ); ?></th>
							<th scope="col"><?php echo esc_html__( 'Country', 'geo-block' ); ?></th>
							<th scope="col"><?php echo esc_html__( 'Area', 'geo-block' ); ?></th>
							<th scope="col"><?php echo esc_html__( 'Request URI', 'geo-block' ); ?></th>
							<th scope="col"><?php echo esc_html__( 'User-Agent', 'geo-block' ); ?></th>
							<th scope="col"><?php echo esc_html__( 'Date (UTC)', 'geo-block' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $entries as $entry ) : ?>
							<tr>
								<td><?php echo esc_html( isset( $entry['ip'] ) ? (string) $entry['ip'] : '' ); ?></td>
								<td>
									<?php
									$country = isset( $entry['country'] ) ? (string) $entry['country'] : '';
									echo esc_html( '' !== $country ? CountryList::name( $country ) . ' (' . $country . ')' : '-' );
									?>
								</td>
								<td><?php echo esc_html( isset( $entry['area'] ) ? (string) $entry['area'] : '' ); ?></td>
								<td><?php echo esc_html( isset( $entry['request_uri'] ) ? (string) $entry['request_uri'] : '' ); ?></td>
								<td><?php echo esc_html( isset( $entry['user_agent'] ) ? (string) $entry['user_agent'] : '' ); ?></td>
								<td><?php echo esc_html( isset( $entry['created_at'] ) ? (string) $entry['created_at'] : '' ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>

				<?php if ( $pages > 1 ) : ?>
					<div class="tablenav"><div class="tablenav-pages">
						<?php
						echo wp_kses_post(
							paginate_links(
								array(
									'base'    => add_query_arg( 'paged', '%#%', admin_url( 'tools.php?page=' . self::SLUG ) ),
									'format'  => '&paged=%#%',
									'current' => $paged,
									'total'   => $pages,
									'type'    => 'plain',
								)
							)
						);
						?>
					</div></div>
				<?php endif; ?>
			<?php endif; ?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>" />
				<?php wp_nonce_field( self::ACTION ); ?>
				<?php submit_button( __( 'Clear log', 'geo-block' ), 'delete', 'submit', false ); ?>
			</form>
		</div>
		<?php
	}
}
