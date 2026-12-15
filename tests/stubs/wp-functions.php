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
 * Returns the site home URL.
 *
 * @param string $path Optional path relative to home.
 *
 * @return string
 */
function home_url( string $path = '' ): string {
	$base = isset( $GLOBALS['geob_test_home_url'] ) ? (string) $GLOBALS['geob_test_home_url'] : 'http://example.test';

	if ( '' === $path ) {
		return $base;
	}

	return rtrim( $base, '/' ) . '/' . ltrim( $path, '/' );
}

/**
 * Removes a trailing slash.
 *
 * @param string $value Value.
 *
 * @return string
 */
function untrailingslashit( string $value ): string {
	return rtrim( $value, '/\\' );
}

/**
 * Appends query arguments to a URL.
 *
 * @param string $key   Query key.
 * @param string $value Query value.
 * @param string $url   Base URL.
 *
 * @return string
 */
function add_query_arg( string $key, string $value, string $url ): string {
	$fragment = '';
	$hash     = strpos( $url, '#' );

	if ( false !== $hash ) {
		$fragment = substr( $url, $hash );
		$url      = substr( $url, 0, $hash );
	}

	$separator = str_contains( $url, '?' ) ? '&' : '?';

	return $url . $separator . rawurlencode( $key ) . '=' . rawurlencode( $value ) . $fragment;
}

/**
 * Locates a template in the active theme or child theme.
 *
 * @param string|array<int, string> $template_names Template name(s).
 *
 * @return string Empty string when no theme template exists.
 */
function locate_template( string|array $template_names ): string {
	unset( $template_names );

	return isset( $GLOBALS['geob_test_locate_template'] ) ? (string) $GLOBALS['geob_test_locate_template'] : '';
}

/**
 * Returns site information.
 *
 * @param string $show Information key.
 *
 * @return string
 */
function get_bloginfo( string $show = '' ): string {
	$defaults = array(
		'name'     => 'Example Site',
		'language' => 'en-US',
	);

	return (string) $GLOBALS['geob_test_bloginfo'][ $show ] ?? $defaults[ $show ] ?? '';
}

/**
 * Returns the current time in WordPress format.
 *
 * @param string $type Type of time to return.
 * @param bool   $gmt  Whether to use GMT.
 *
 * @return string
 */
function current_time( string $type = 'mysql', bool $gmt = false ): string {
	unset( $gmt );

	if ( isset( $GLOBALS['geob_test_current_time'] ) ) {
		return (string) $GLOBALS['geob_test_current_time'];
	}

	if ( 'timestamp' === $type ) {
		return gmdate( 'Y-m-d H:i:s' );
	}

	return gmdate( 'Y-m-d H:i:s' );
}

/**
 * Records an event schedule.
 *
 * @param int    $timestamp Unix timestamp.
 * @param string $recurrence Recurrence.
 * @param string $hook Hook name.
 *
 * @return bool
 */
function wp_schedule_event( int $timestamp, string $recurrence, string $hook ): bool {
	$GLOBALS['geob_test_scheduled'][] = array(
		'timestamp'  => $timestamp,
		'recurrence' => $recurrence,
		'hook'       => $hook,
	);

	return true;
}

/**
 * Records clearing a scheduled hook.
 *
 * @param string $hook Hook name.
 *
 * @return bool
 */
function wp_clear_scheduled_hook( string $hook ): bool {
	$GLOBALS['geob_test_cleared_schedule'][] = $hook;

	return true;
}

/**
 * Records a dbDelta schema call.
 *
 * @param string $sql Schema SQL.
 *
 * @return array<int, string>
 */
function dbDelta( string $sql ): array {
	$GLOBALS['geob_test_dbdelta'][] = $sql;

	return array( $sql );
}

/**
 * Sets the HTTP status header.
 *
 * @param int $code Status code.
 *
 * @return void
 */
function status_header( int $code ): void {
	$GLOBALS['geob_test_status_header'] = $code;
}

/**
 * Sends no-cache headers.
 *
 * @return void
 */
function nocache_headers(): void {
	$GLOBALS['geob_test_nocache_headers'] = true;
}

/**
 * Redirects the browser to a URL.
 *
 * @param string $location Target URL.
 * @param int    $status   HTTP status.
 *
 * @return bool
 */
function wp_redirect( string $location, int $status = 302 ): bool {
	$GLOBALS['geob_test_redirect'] = array(
		'location' => $location,
		'status'   => $status,
	);

	return true;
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

/**
 * Whether the current request targets wp-admin.
 *
 * @return bool
 */
function is_admin(): bool {
	return ! empty( $GLOBALS['geob_test_is_admin'] );
}

/**
 * Whether the current request is admin-ajax.php.
 *
 * @return bool
 */
function wp_doing_ajax(): bool {
	return ! empty( $GLOBALS['geob_test_is_ajax'] );
}

/**
 * Whether the current request is wp-cron.php.
 *
 * @return bool
 */
function wp_doing_cron(): bool {
	return ! empty( $GLOBALS['geob_test_is_cron'] );
}

/**
 * Whether the current request is a feed.
 *
 * @return bool
 */
function is_feed(): bool {
	return ! empty( $GLOBALS['geob_test_is_feed'] );
}

/**
 * Returns a query variable.
 *
 * @param string $key Variable name.
 *
 * @return mixed
 */
function get_query_var( string $key ): mixed {
	if ( 'sitemap' === $key && isset( $GLOBALS['geob_test_sitemap'] ) ) {
		return $GLOBALS['geob_test_sitemap'];
	}

	return '';
}

/**
 * Whether the current request is a sitemap.
 *
 * @return bool
 */
function is_sitemap(): bool {
	return ! empty( $GLOBALS['geob_test_is_sitemap'] );
}

/**
 * Whether the current request is a WooCommerce request.
 *
 * @return bool
 */
function is_woocommerce(): bool {
	return ! empty( $GLOBALS['geob_test_is_woocommerce'] );
}

/**
 * Whether the current request is the cart page.
 *
 * @return bool
 */
function is_cart(): bool {
	return ! empty( $GLOBALS['geob_test_is_cart'] );
}

/**
 * Whether the current request is the checkout page.
 *
 * @return bool
 */
function is_checkout(): bool {
	return ! empty( $GLOBALS['geob_test_is_checkout'] );
}

/**
 * Whether the current request is the account page.
 *
 * @return bool
 */
function is_account_page(): bool {
	return ! empty( $GLOBALS['geob_test_is_account_page'] );
}

/**
 * Whether a user is logged in.
 *
 * @return bool
 */
function is_user_logged_in(): bool {
	return ! empty( $GLOBALS['geob_test_logged_in'] );
}
