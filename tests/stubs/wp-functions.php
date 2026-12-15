<?php
/**
 * Minimal WordPress function stubs for unit tests.
 *
 * Only the functions the settings layer touches are provided. Behaviour mirrors
 * WordPress closely enough for assertions about our own logic; the real
 * implementation is exercised in the end to end task.
 *
 * @package GeoBlock
 */

declare( strict_types = 1 );

if ( ! isset( $GLOBALS['geob_test_options'] ) ) {
	$GLOBALS['geob_test_options'] = array();
}

if ( ! isset( $GLOBALS['geob_test_filters'] ) ) {
	$GLOBALS['geob_test_filters'] = array();
}

/**
 * Resets the in-memory option store.
 *
 * @return void
 */
function geob_test_reset_options(): void {
	$GLOBALS['geob_test_options'] = array();
}

/**
 * Reads an option from the in-memory store.
 *
 * @param string $option  Option name.
 * @param mixed  $default Value returned when the option is missing.
 *
 * @return mixed
 */
function get_option( string $option, mixed $default = false ): mixed {
	return array_key_exists( $option, $GLOBALS['geob_test_options'] )
		? $GLOBALS['geob_test_options'][ $option ]
		: $default;
}

/**
 * Adds an option when it does not exist yet.
 *
 * @param string $option Option name.
 * @param mixed  $value  Option value.
 *
 * @return bool
 */
function add_option( string $option, mixed $value ): bool {
	if ( array_key_exists( $option, $GLOBALS['geob_test_options'] ) ) {
		return false;
	}

	$GLOBALS['geob_test_options'][ $option ] = $value;

	return true;
}

/**
 * Updates an option and reports whether the stored value changed.
 *
 * @param string $option Option name.
 * @param mixed  $value  New value.
 *
 * @return bool
 */
function update_option( string $option, mixed $value ): bool {
	$exists = array_key_exists( $option, $GLOBALS['geob_test_options'] );

	if ( $exists && $GLOBALS['geob_test_options'][ $option ] === $value ) {
		return false;
	}

	$GLOBALS['geob_test_options'][ $option ] = $value;

	return true;
}

/**
 * Deletes an option.
 *
 * @param string $option Option name.
 *
 * @return bool
 */
function delete_option( string $option ): bool {
	if ( ! array_key_exists( $option, $GLOBALS['geob_test_options'] ) ) {
		return false;
	}

	unset( $GLOBALS['geob_test_options'][ $option ] );

	return true;
}

/**
 * Runs the registered callbacks for a filter.
 *
 * @param string $hook  Filter name.
 * @param mixed  $value Filtered value.
 * @param mixed  ...$args Extra callback arguments.
 *
 * @return mixed
 */
function apply_filters( string $hook, mixed $value, mixed ...$args ): mixed {
	foreach ( $GLOBALS['geob_test_filters'][ $hook ] ?? array() as $callback ) {
		$value = $callback( $value, ...$args );
	}

	return $value;
}

/**
 * Removes slashes added by WordPress. Stub with core semantics.
 *
 * @param mixed $value Slashed value.
 *
 * @return mixed
 */
function wp_unslash( mixed $value ): mixed {
	if ( is_array( $value ) ) {
		return array_map( 'wp_unslash', $value );
	}

	return is_string( $value ) ? stripslashes( $value ) : $value;
}

/**
 * Returns the uploads directory description.
 *
 * Tests may override the result through $GLOBALS['geob_test_upload_dir'] so
 * files can be created in a temporary directory.
 *
 * @return array<string, string>
 */
function wp_get_upload_dir(): array {
	if ( isset( $GLOBALS['geob_test_upload_dir'] ) && is_array( $GLOBALS['geob_test_upload_dir'] ) ) {
		return $GLOBALS['geob_test_upload_dir'];
	}

	return array(
		'basedir' => '/var/www/html/wp-content/uploads',
		'baseurl' => 'http://example.test/wp-content/uploads',
	);
}

/**
 * Creates a directory recursively.
 *
 * @param string $target Directory path.
 *
 * @return bool
 */
function wp_mkdir_p( string $target ): bool {
	return is_dir( $target ) || mkdir( $target, 0777, true );
}

/**
 * Strips tags and line breaks from a text field.
 *
 * @param string $value Raw value.
 *
 * @return string
 */
function sanitize_text_field( string $value ): string {
	return trim( preg_replace( '/[\r\n\t ]+/', ' ', strip_tags( $value ) ) );
}

/**
 * Normalises a key to lowercase letters, digits, underscores and dashes.
 *
 * @param string $key Raw key.
 *
 * @return string
 */
function sanitize_key( string $key ): string {
	return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $key ) );
}

/**
 * Sanitizes a URL for storage, dropping disallowed protocols.
 *
 * @param string $url Raw URL.
 *
 * @return string
 */
function esc_url_raw( string $url ): string {
	$url = trim( $url );

	if ( '' === $url ) {
		return '';
	}

	$parts = parse_url( $url );

	if ( false === $parts ) {
		return '';
	}

	if ( isset( $parts['scheme'] ) ) {
		$allowed = array( 'http', 'https', 'mailto', 'ftp', 'ftps' );

		if ( ! in_array( strtolower( $parts['scheme'] ), $allowed, true ) ) {
			return '';
		}
	}

	return preg_replace( '/[\x00-\x20\x7f]/', '', $url );
}

/**
 * Normalises directory separators.
 *
 * @param string $path Raw path.
 *
 * @return string
 */
function wp_normalize_path( string $path ): string {
	$path = str_replace( '\\', '/', $path );

	return preg_replace( '#(?<=.)/+#', '/', $path );
}

/**
 * Parses a URL.
 *
 * @param string $url       URL to parse.
 * @param int    $component Component constant.
 *
 * @return mixed
 */
function wp_parse_url( string $url, int $component = -1 ): mixed {
	return parse_url( $url, $component ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
}

/**
 * Appends a trailing slash.
 *
 * @param string $value Path.
 *
 * @return string
 */
function trailingslashit( string $value ): string {
	return rtrim( $value, '/\\' ) . '/';
}

/**
 * Returns the absolute integer value.
 *
 * @param mixed $value Raw value.
 *
 * @return int
 */
function absint( mixed $value ): int {
	return abs( (int) $value );
}
