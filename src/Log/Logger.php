<?php
/**
 * Block log writer.
 *
 * @package GeoBlock
 */

declare( strict_types = 1 );

namespace GeoBlock\Log;

use GeoBlock\Http\Gatekeeper;
use GeoBlock\Rules\Decision;
use GeoBlock\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Writes blocked request entries to the log table.
 *
 * Logging is opt-in (D8) and must never break the response: every database
 * failure is swallowed here and surfaced only by diagnostics.
 */
final class Logger {

	/**
	 * Maximum length of the request URI and User-Agent columns.
	 */
	private const MAX_TEXT = 255;

	/**
	 * Writes a log row built from the current gatekeeper state.
	 *
	 * Optional entry keys override the current request values; unknown keys
	 * are dropped so a filter cannot inject arbitrary columns.
	 *
	 * @param array<string, mixed> $entry Optional overrides.
	 *
	 * @return void
	 */
	public static function log( array $entry = array() ): void {
		if ( ! Settings::logEnabled() ) {
			return;
		}

		if ( Decision::Block !== Gatekeeper::decision() ) {
			return;
		}

		global $wpdb;

		if ( ! isset( $wpdb ) || ! is_object( $wpdb ) ) {
			return;
		}

		$request_uri = Gatekeeper::requestUri();
		$path        = wp_parse_url( $request_uri, PHP_URL_PATH );
		$path        = is_string( $path ) ? $path : '';

		$row = array(
			'created_at'  => current_time( 'mysql', true ),
			'ip'          => Gatekeeper::ip() ?? '',
			'country'     => Gatekeeper::country() ?? '',
			'area'        => Gatekeeper::area() ?? '',
			'request_uri' => $path,
			'user_agent'  => self::requestUserAgent(),
			'reason'      => Gatekeeper::reason() ?? '',
		);

		foreach ( $entry as $key => $value ) {
			if ( array_key_exists( $key, $row ) ) {
				$row[ $key ] = is_scalar( $value ) ? (string) $value : '';
			}
		}

		/**
		 * Filters the log row before it is inserted.
		 *
		 * @param array<string, string> $row Log row.
		 */
		$filtered = apply_filters( 'geob_log_entry', $row );

		if ( ! is_array( $filtered ) ) {
			$filtered = $row;
		}

		$final = array();

		foreach ( array_keys( $row ) as $column ) {
			$value            = $filtered[ $column ] ?? $row[ $column ];
			$final[ $column ] = is_scalar( $value ) ? (string) $value : '';
		}

		$final['request_uri'] = substr( $final['request_uri'], 0, self::MAX_TEXT );
		$final['user_agent']  = substr( $final['user_agent'], 0, self::MAX_TEXT );

		try {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Plugin log table; insert is the only write path.
			$wpdb->insert(
				LogInstaller::tableName(),
				$final,
				array( '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
			);
		} catch ( \Throwable $exception ) {
			// Logging must never block the response; diagnostics report failures.
			unset( $exception );
		}
	}

	/**
	 * Logs a blocked request with an unknown country reason.
	 *
	 * @return void
	 */
	public static function logUnknownCountry(): void {
		self::log( array( 'reason' => 'unknown_country' ) );
	}

	/**
	 * Logs a blocked request caused by a missing or broken database.
	 *
	 * @return void
	 */
	public static function logMissingDb(): void {
		self::log( array( 'reason' => 'db_missing' ) );
	}

	/**
	 * Returns the sanitised request User-Agent.
	 *
	 * @return string
	 */
	private static function requestUserAgent(): string {
		if ( ! isset( $_SERVER['HTTP_USER_AGENT'] ) || ! is_string( $_SERVER['HTTP_USER_AGENT'] ) ) {
			return '';
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Passed through sanitize_text_field() before storage.
		return sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) );
	}
}
