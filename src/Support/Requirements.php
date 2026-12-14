<?php
/**
 * Environment requirements check.
 *
 * @package GeoBlock
 */

declare( strict_types = 1 );

namespace GeoBlock\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Verifies that PHP and WordPress versions meet the plugin requirements.
 */
final class Requirements {

	/**
	 * Minimum supported PHP version.
	 */
	private const MIN_PHP = '8.1';

	/**
	 * Minimum supported WordPress version.
	 */
	private const MIN_WP = '6.4';

	/**
	 * Checks requirements and registers an admin notice when they are not met.
	 *
	 * @return bool True when the environment is supported.
	 */
	public static function satisfied(): bool {
		$errors = self::errors();

		if ( array() === $errors ) {
			return true;
		}

		add_action(
			'admin_notices',
			static function () use ( $errors ): void {
				self::render( $errors );
			}
		);

		return false;
	}

	/**
	 * Collects human readable requirement violations.
	 *
	 * @return string[]
	 */
	private static function errors(): array {
		$errors = array();

		if ( version_compare( PHP_VERSION, self::MIN_PHP, '<' ) ) {
			$errors[] = sprintf(
				/* translators: 1: minimum PHP version, 2: current PHP version. */
				__( 'Geo Block requires PHP %1$s or newer. The current version is %2$s.', 'geo-block' ),
				self::MIN_PHP,
				PHP_VERSION
			);
		}

		$wp_version = self::wp_version();

		if ( '' !== $wp_version && version_compare( $wp_version, self::MIN_WP, '<' ) ) {
			$errors[] = sprintf(
				/* translators: 1: minimum WordPress version, 2: current WordPress version. */
				__( 'Geo Block requires WordPress %1$s or newer. The current version is %2$s.', 'geo-block' ),
				self::MIN_WP,
				$wp_version
			);
		}

		return $errors;
	}

	/**
	 * Resolves the current WordPress version.
	 *
	 * @return string Version string or an empty string when unavailable.
	 */
	private static function wp_version(): string {
		global $wp_version;

		if ( isset( $wp_version ) && is_string( $wp_version ) && '' !== $wp_version ) {
			return $wp_version;
		}

		if ( function_exists( 'get_bloginfo' ) ) {
			return (string) get_bloginfo( 'version' );
		}

		return '';
	}

	/**
	 * Renders requirement errors for administrators.
	 *
	 * @param string[] $errors Error messages.
	 *
	 * @return void
	 */
	private static function render( array $errors ): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		foreach ( $errors as $error ) {
			printf( '<div class="notice notice-error"><p>%s</p></div>', esc_html( $error ) );
		}
	}
}
