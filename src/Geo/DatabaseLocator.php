<?php
/**
 * Location and protection of the local MaxMind GeoLite2 database.
 *
 * @package GeoBlock
 */

declare( strict_types = 1 );

namespace GeoBlock\Geo;

use GeoBlock\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Resolves where the GeoLite2 database lives and validates that it stays
 * inside the uploads directory.
 *
 * The database file is uploaded manually (D7), so the plugin must be strict
 * about the configured path: only an existing .mmdb file whose canonical path
 * is inside uploads is ever opened. The directory itself is created with a
 * deny rule and an empty index.php so the database is not publicly readable.
 */
final class DatabaseLocator {

	/**
	 * Directory under uploads owned by the plugin.
	 */
	private const SUBDIRECTORY = 'geo-block';

	/**
	 * Default database file name.
	 */
	private const FILENAME = 'GeoLite2-Country.mmdb';

	/**
	 * Returns the database path that should be used for lookups and status.
	 *
	 * The configured setting wins when it is a plausible .mmdb path inside
	 * uploads; otherwise the default location below uploads is returned. The
	 * file does not need to exist yet: callers report a missing database
	 * through their own status or error code.
	 *
	 * @return string|null Absolute path, or null when uploads are unavailable.
	 */
	public static function resolve(): ?string {
		$configured = Settings::dbPath();

		if ( '' !== $configured && self::isWithinUploads( $configured ) ) {
			return $configured;
		}

		$default = self::defaultPath();

		return '' === $default ? null : $default;
	}

	/**
	 * Checks whether a real file may be opened as the GeoIP database.
	 *
	 * Rejects a missing or unreadable file, a non-.mmdb extension, any
	 * traversal segment and a symlink that resolves outside uploads.
	 *
	 * @param string $path Candidate path.
	 *
	 * @return bool
	 */
	public static function isAllowedPath( string $path ): bool {
		if ( ! self::isWithinUploads( $path ) ) {
			return false;
		}

		$real = realpath( $path );

		if ( false === $real || ! is_file( $real ) ) {
			return false;
		}

		$uploads = self::uploadsBase();

		if ( null === $uploads ) {
			return false;
		}

		$real_uploads = realpath( $uploads );

		if ( false === $real_uploads ) {
			return false;
		}

		$prefix    = trailingslashit( wp_normalize_path( $real_uploads ) );
		$real_path = wp_normalize_path( $real );

		return str_starts_with( $real_path, $prefix ) && strlen( $real_path ) > strlen( $prefix );
	}

	/**
	 * Creates the protected uploads/geo-block directory.
	 *
	 * Generates .htaccess (Apache 2.4 and 2.2 rules) and index.php so the
	 * database cannot be fetched over HTTP on servers that honour them.
	 *
	 * @return void
	 */
	public static function ensureDirectory(): void {
		$uploads = self::uploadsBase();

		if ( null === $uploads ) {
			return;
		}

		$directory = trailingslashit( $uploads ) . self::SUBDIRECTORY;

		if ( ! is_dir( $directory ) ) {
			wp_mkdir_p( $directory );
		}

		if ( ! is_dir( $directory ) ) {
			return;
		}

		$htaccess = "# Geo Block: deny direct access to the GeoLite2 database.\n"
			. "<IfModule mod_authz_core.c>\n"
			. "\tRequire all denied\n"
			. "</IfModule>\n"
			. "<IfModule !mod_authz_core.c>\n"
			. "\tOrder allow,deny\n"
			. "\tDeny from all\n"
			. "</IfModule>\n";

		self::writeFile( trailingslashit( $directory ) . '.htaccess', $htaccess );
		self::writeFile( trailingslashit( $directory ) . 'index.php', "<?php\n// Silence is golden.\n" );
	}

	/**
	 * Builds the default database path below uploads.
	 *
	 * @return string Absolute path or an empty string when uploads are unavailable.
	 */
	private static function defaultPath(): string {
		$uploads = self::uploadsBase();

		if ( null === $uploads ) {
			return '';
		}

		return trailingslashit( $uploads ) . self::SUBDIRECTORY . '/' . self::FILENAME;
	}

	/**
	 * Returns the normalised uploads base directory.
	 *
	 * @return string|null Null when WordPress cannot report an uploads directory.
	 */
	private static function uploadsBase(): ?string {
		$uploads = wp_get_upload_dir();

		if ( ! is_array( $uploads ) || empty( $uploads['basedir'] ) || ! is_string( $uploads['basedir'] ) ) {
			return null;
		}

		$base = rtrim( wp_normalize_path( $uploads['basedir'] ), '/' );

		return '' === $base ? null : $base;
	}

	/**
	 * Textual containment and extension checks, without requiring existence.
	 *
	 * @param string $path Candidate path.
	 *
	 * @return bool
	 */
	private static function isWithinUploads( string $path ): bool {
		if ( '' === $path || str_contains( $path, "\0" ) ) {
			return false;
		}

		$normalized = wp_normalize_path( $path );

		if ( 1 === preg_match( '#(^|/)\.\.(/|$)#', $normalized ) ) {
			return false;
		}

		if ( '.mmdb' !== strtolower( substr( $normalized, -5 ) ) ) {
			return false;
		}

		$uploads = self::uploadsBase();

		if ( null === $uploads ) {
			return false;
		}

		return str_starts_with( $normalized, trailingslashit( $uploads ) );
	}

	/**
	 * Writes a file inside the plugin directory.
	 *
	 * @param string $path     Target path.
	 * @param string $contents File contents.
	 *
	 * @return void
	 */
	private static function writeFile( string $path, string $contents ): void {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Direct write of a non-versioned .htaccess / index.php guard file.
		file_put_contents( $path, $contents );
	}
}
