<?php
/**
 * Plugin settings storage and typed access.
 *
 * @package GeoBlock
 */

declare( strict_types = 1 );

namespace GeoBlock\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Single source of truth for the plugin configuration.
 *
 * All values live in one option array so a save, a migration and a backup are
 * atomic operations. Getters return typed values and fall back to sane defaults
 * when the stored option is incomplete or malformed.
 */
final class Settings {

	/**
	 * Option holding the settings array.
	 */
	public const OPTION = 'geob_settings';

	/**
	 * Option holding the settings schema version.
	 */
	public const VERSION_OPTION = 'geob_settings_version';

	/**
	 * Current settings schema version.
	 */
	public const SCHEMA_VERSION = 1;

	/**
	 * Memoised settings for the current request.
	 *
	 * @var array<string, mixed>|null
	 */
	private static ?array $cache = null;

	/**
	 * Returns the complete default settings array.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		return array(
			'enabled'            => true,
			'mode'               => 'allow',
			'countries'          => array( 'PL' ),
			'redirect_url'       => '',
			'fallback_status'    => 403,
			'areas'              => array(
				'frontend'    => true,
				'woocommerce' => true,
				'ajax'        => true,
				'rest'        => true,
				'login'       => true,
				'admin'       => true,
				'feeds'       => true,
				'sitemap'     => true,
				'cron'        => true,
			),
			'bypass'             => array(
				'logged_in'   => true,
				'capability'  => 'manage_options',
				'trusted_ips' => array(),
				'search_bots' => true,
			),
			'fail_mode'          => 'open',
			'log_enabled'        => false,
			'log_retention_days' => 30,
			'db_path'            => self::default_database_path(),
		);
	}

	/**
	 * Returns the stored settings merged over the defaults.
	 *
	 * Nested groups are merged recursively so an option saved by an older
	 * plugin version still yields a complete structure.
	 *
	 * @return array<string, mixed>
	 */
	public static function all(): array {
		if ( null !== self::$cache ) {
			return self::$cache;
		}

		$stored   = get_option( self::OPTION, array() );
		$settings = self::merge( self::defaults(), is_array( $stored ) ? $stored : array() );

		/**
		 * Filters the complete settings array.
		 *
		 * @param array<string, mixed> $settings Merged settings.
		 */
		$filtered = apply_filters( 'geob_settings', $settings );

		self::$cache = is_array( $filtered ) ? $filtered : $settings;

		return self::$cache;
	}

	/**
	 * Drops the per request cache.
	 *
	 * @return void
	 */
	public static function flushCache(): void {
		self::$cache = null;
	}

	/**
	 * Whether the plugin enforces any rule.
	 *
	 * @return bool
	 */
	public static function enabled(): bool {
		return (bool) ( self::all()['enabled'] ?? true );
	}

	/**
	 * Access mode: allow list or block list.
	 *
	 * @return string Either "allow" or "block".
	 */
	public static function mode(): string {
		$mode = self::all()['mode'] ?? 'allow';

		return in_array( $mode, array( 'allow', 'block' ), true ) ? (string) $mode : 'allow';
	}

	/**
	 * Selected countries as ISO2 codes.
	 *
	 * @return string[]
	 */
	public static function countries(): array {
		$countries = self::all()['countries'] ?? array();
		$clean     = array();

		foreach ( (array) $countries as $country ) {
			if ( is_string( $country ) && '' !== $country ) {
				$clean[] = strtoupper( $country );
			}
		}

		return $clean;
	}

	/**
	 * Redirect target used for blocked requests.
	 *
	 * @return string Empty string when the fallback response should be used.
	 */
	public static function redirectUrl(): string {
		$url = self::all()['redirect_url'] ?? '';

		return is_string( $url ) ? $url : '';
	}

	/**
	 * HTTP status used when no redirect target is configured.
	 *
	 * @return int 403 or 404.
	 */
	public static function fallbackStatus(): int {
		$status = (int) ( self::all()['fallback_status'] ?? 403 );

		return in_array( $status, array( 403, 404 ), true ) ? $status : 403;
	}

	/**
	 * Whether a request area is protected.
	 *
	 * @param string $name Area name, for example "frontend".
	 *
	 * @return bool False for unknown areas.
	 */
	public static function area( string $name ): bool {
		$areas = self::all()['areas'] ?? array();

		if ( is_array( $areas ) && array_key_exists( $name, $areas ) ) {
			return (bool) $areas[ $name ];
		}

		$defaults = self::defaults();

		return (bool) ( $defaults['areas'][ $name ] ?? false );
	}

	/**
	 * Whether logged in users with the bypass capability skip the check.
	 *
	 * @return bool
	 */
	public static function bypassLoggedIn(): bool {
		return (bool) ( self::all()['bypass']['logged_in'] ?? true );
	}

	/**
	 * Capability granting the logged in bypass.
	 *
	 * @return string
	 */
	public static function bypassCapability(): string {
		$capability = self::all()['bypass']['capability'] ?? 'manage_options';

		return is_string( $capability ) && '' !== $capability ? $capability : 'manage_options';
	}

	/**
	 * Trusted IP addresses and CIDR blocks.
	 *
	 * @return string[]
	 */
	public static function trustedIps(): array {
		$ips = self::all()['bypass']['trusted_ips'] ?? array();

		return is_array( $ips ) ? array_values( array_filter( $ips, 'is_string' ) ) : array();
	}

	/**
	 * Whether known search engine bots skip the check.
	 *
	 * @return bool
	 */
	public static function searchBots(): bool {
		return (bool) ( self::all()['bypass']['search_bots'] ?? true );
	}

	/**
	 * Behaviour when the country cannot be resolved.
	 *
	 * @return string Either "open" or "closed".
	 */
	public static function failMode(): string {
		$mode = self::all()['fail_mode'] ?? 'open';

		return in_array( $mode, array( 'open', 'closed' ), true ) ? (string) $mode : 'open';
	}

	/**
	 * Whether blocked requests are logged.
	 *
	 * @return bool
	 */
	public static function logEnabled(): bool {
		return (bool) ( self::all()['log_enabled'] ?? false );
	}

	/**
	 * Log retention window in days, clamped to the supported range.
	 *
	 * @return int
	 */
	public static function retentionDays(): int {
		$days = (int) ( self::all()['log_retention_days'] ?? 30 );

		return max( 1, min( 365, $days ) );
	}

	/**
	 * Absolute path of the GeoLite2 country database.
	 *
	 * @return string Empty string when the uploads directory is unavailable.
	 */
	public static function dbPath(): string {
		$path = self::all()['db_path'] ?? '';

		if ( is_string( $path ) && '' !== $path ) {
			return $path;
		}

		return self::default_database_path();
	}

	/**
	 * Writes settings after sanitization.
	 *
	 * Partial arrays are merged over the stored values, so updating one option
	 * never resets the rest. The schema version is only bumped once the write
	 * succeeded.
	 *
	 * @param array<string, mixed> $data Values to change.
	 *
	 * @return bool True when the option holds the sanitized values.
	 */
	public static function update( array $data ): bool {
		$clean = Sanitizer::sanitize( self::merge( self::all(), $data ) );

		$saved       = update_option( self::OPTION, $clean );
		self::$cache = $clean;

		if ( ! $saved && get_option( self::OPTION, null ) !== $clean ) {
			self::$cache = null;

			return false;
		}

		update_option( self::VERSION_OPTION, self::SCHEMA_VERSION );

		return true;
	}

	/**
	 * Sanitization callback for the Settings API.
	 *
	 * @param mixed $input Raw option value posted by the settings form.
	 *
	 * @return array<string, mixed>
	 */
	public static function sanitizeCallback( mixed $input ): array {
		if ( ! is_array( $input ) ) {
			return self::all();
		}

		return Sanitizer::sanitize( $input );
	}

	/**
	 * Stores default settings when the plugin runs for the first time.
	 *
	 * @return void
	 */
	public static function installDefaults(): void {
		if ( false === get_option( self::OPTION, false ) ) {
			add_option( self::OPTION, self::defaults() );
			add_option( self::VERSION_OPTION, self::SCHEMA_VERSION );
		}

		self::$cache = null;
	}

	/**
	 * Brings stored settings up to the current schema.
	 *
	 * Missing keys are added and junk values are normalised, but values the
	 * user configured are preserved. Migration is skipped when the option was
	 * written by a newer plugin version.
	 *
	 * @return void
	 */
	public static function maybeMigrate(): void {
		$stored_version = (int) get_option( self::VERSION_OPTION, 0 );

		if ( $stored_version > self::SCHEMA_VERSION ) {
			return;
		}

		if ( false === get_option( self::OPTION, false ) ) {
			self::installDefaults();

			return;
		}

		if ( self::SCHEMA_VERSION === $stored_version ) {
			return;
		}

		$clean = Sanitizer::sanitize( self::all() );

		update_option( self::OPTION, $clean );
		update_option( self::VERSION_OPTION, self::SCHEMA_VERSION );

		self::$cache = null;
	}

	/**
	 * Recursively merges stored values over defaults.
	 *
	 * Only keys known to the defaults survive, and a value with the wrong
	 * shape (for example a string where an array is expected) is ignored.
	 *
	 * @param array<string, mixed> $defaults Default structure.
	 * @param array<string, mixed> $stored   Stored values.
	 *
	 * @return array<string, mixed>
	 */
	private static function merge( array $defaults, array $stored ): array {
		$merged = $defaults;

		foreach ( $stored as $key => $value ) {
			if ( ! array_key_exists( $key, $defaults ) ) {
				continue;
			}

			$default_value = $defaults[ $key ];

			if ( is_array( $default_value ) && ! array_is_list( $default_value ) && is_array( $value ) ) {
				$merged[ $key ] = self::merge( $default_value, $value );
				continue;
			}

			if ( is_array( $value ) === is_array( $default_value ) ) {
				$merged[ $key ] = $value;
			}
		}

		return $merged;
	}

	/**
	 * Builds the default GeoLite2 database path inside the uploads directory.
	 *
	 * @return string Absolute path or an empty string when uploads are unavailable.
	 */
	private static function default_database_path(): string {
		$uploads = wp_get_upload_dir();

		if ( ! is_array( $uploads ) || empty( $uploads['basedir'] ) ) {
			return '';
		}

		return trailingslashit( $uploads['basedir'] ) . 'geo-block/GeoLite2-Country.mmdb';
	}
}
