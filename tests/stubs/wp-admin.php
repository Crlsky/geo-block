<?php
/**
 * WordPress admin and i18n stubs for render level unit tests.
 *
 * The records live in globals so a test can assert which hooks and settings
 * were registered; rendering helpers produce real markup that the tests can
 * inspect for escaping and field names.
 *
 * @package GeoBlock
 */

declare( strict_types = 1 );

if ( ! isset( $GLOBALS['geob_test_hooks'] ) ) {
	$GLOBALS['geob_test_hooks']               = array();
	$GLOBALS['geob_test_hook_priorities']     = array();
	$GLOBALS['geob_test_filter_args']         = array();
	$GLOBALS['geob_test_actions']             = array();
	$GLOBALS['geob_test_sections']            = array();
	$GLOBALS['geob_test_fields']              = array();
	$GLOBALS['geob_test_registered_settings'] = array();
	$GLOBALS['geob_test_options_page']        = array();
}

/**
 * Records an action callback.
 *
 * @param string       $hook     Hook name.
 * @param callable     $callback Callback.
 * @param int          $priority Priority.
 * @param int          $args     Argument count.
 *
 * @return void
 */
function add_action( string $hook, callable $callback, int $priority = 10, int $args = 1 ): void {
	$GLOBALS['geob_test_hooks'][ $hook ][]   = $callback;
	$GLOBALS['geob_test_hook_priorities'][ $hook ][] = $priority;
	unset( $args );
}

/**
 * Records an action firing.
 *
 * @param string $hook Hook name.
 * @param mixed  ...$args Action arguments.
 *
 * @return void
 */
function do_action( string $hook, mixed ...$args ): void {
	$GLOBALS['geob_test_actions'][] = array(
		'hook' => $hook,
		'args' => $args,
	);
}

/**
 * Records a filter callback.
 *
 * @param string   $hook     Hook name.
 * @param callable $callback Callback.
 * @param int      $priority Priority.
 * @param int      $args     Argument count.
 *
 * @return void
 */
function add_filter( string $hook, callable $callback, int $priority = 10, int $args = 1 ): void {
	$GLOBALS['geob_test_hooks'][ $hook ][]   = $callback;
	$GLOBALS['geob_test_hook_priorities'][ $hook ][] = $priority;
	$GLOBALS['geob_test_filter_args'][ $hook ][]     = $args;
	$GLOBALS['geob_test_filters'][ $hook ][] = $callback;
}

/**
 * Records the options page definition.
 *
 * @param string   $page_title Page title.
 * @param string   $menu_title Menu title.
 * @param string   $capability Capability.
 * @param string   $menu_slug  Slug.
 * @param callable $callback   Render callback.
 *
 * @return string
 */
function add_options_page( string $page_title, string $menu_title, string $capability, string $menu_slug, callable $callback ): string {
	$GLOBALS['geob_test_options_page'] = array(
		'page_title' => $page_title,
		'menu_title' => $menu_title,
		'capability' => $capability,
		'slug'       => $menu_slug,
		'callback'   => $callback,
	);

	return 'settings_page_' . $menu_slug;
}

/**
 * Records a Tools page definition.
 *
 * @param string   $page_title Page title.
 * @param string   $menu_title Menu title.
 * @param string   $capability Capability.
 * @param string   $menu_slug  Menu slug.
 * @param callable $callback   Render callback.
 *
 * @return string
 */
function add_management_page( string $page_title, string $menu_title, string $capability, string $menu_slug, callable $callback ): string {
	$GLOBALS['geob_test_management_page'] = array(
		'page_title' => $page_title,
		'menu_title' => $menu_title,
		'capability' => $capability,
		'slug'       => $menu_slug,
		'callback'   => $callback,
	);

	return 'tools_page_' . $menu_slug;
}

/**
 * Records a registered setting.
 *
 * @param string               $group  Group name.
 * @param string               $option Option name.
 * @param array<string, mixed> $args   Registration arguments.
 *
 * @return void
 */
function register_setting( string $group, string $option, array $args = array() ): void {
	$GLOBALS['geob_test_registered_settings'][ $option ] = array(
		'group' => $group,
		'args'  => $args,
	);
}

/**
 * Records a settings section.
 *
 * @param string   $id       Section id.
 * @param string   $title    Title.
 * @param callable $callback Intro callback.
 * @param string   $page     Page slug.
 *
 * @return void
 */
function add_settings_section( string $id, string $title, callable $callback, string $page ): void {
	$GLOBALS['geob_test_sections'][ $id ] = array(
		'title'    => $title,
		'callback' => $callback,
		'page'     => $page,
	);
}

/**
 * Records a settings field.
 *
 * @param string   $id       Field id.
 * @param string   $title    Label.
 * @param callable $callback Render callback.
 * @param string   $page     Page slug.
 * @param string   $section  Section id.
 *
 * @return void
 */
function add_settings_field( string $id, string $title, callable $callback, string $page, string $section ): void {
	$GLOBALS['geob_test_fields'][ $section ][ $id ] = array(
		'title'    => $title,
		'callback' => $callback,
	);
}

/**
 * Renders the section intros and field callbacks that were registered.
 *
 * @param string $page Page slug.
 *
 * @return void
 */
function do_settings_sections( string $page ): void {
	foreach ( $GLOBALS['geob_test_sections'] as $section_id => $section ) {
		echo '<h2>' . esc_html( $section['title'] ) . '</h2>';
		call_user_func( $section['callback'], array() );

		foreach ( $GLOBALS['geob_test_fields'][ $section_id ] ?? array() as $field_id => $field ) {
			echo '<div id="' . esc_attr( $field_id ) . '">' . esc_html( $field['title'] ) . '<br />';
			call_user_func( $field['callback'], array() );
			echo '</div>';
		}
	}
}

/**
 * Outputs the settings group marker.
 *
 * @param string $group Group name.
 *
 * @return void
 */
function settings_fields( string $group ): void {
	echo '<input type="hidden" name="option_page" value="' . esc_attr( $group ) . '" />';
}

/**
 * Outputs a submit button.
 *
 * @param string|null $text  Button text.
 * @param string      $type  Button class suffix.
 * @param string      $name  Button name attribute.
 * @param bool        $wrap  Whether to wrap in a paragraph.
 *
 * @return void
 */
function submit_button( ?string $text = null, string $type = 'primary', string $name = 'submit', bool $wrap = true ): void {
	unset( $type, $name, $wrap );
	$label = $text ?? 'Save';
	echo '<button type="submit" class="button button-primary">' . esc_html( $label ) . '</button>';
}

/**
 * No pending settings errors in the test harness.
 *
 * @return void
 */
function settings_errors(): void {}

/**
 * Returns the admin page title.
 *
 * @return string
 */
function get_admin_page_title(): string {
	return 'Geo Block';
}

/**
 * Grants every capability in the test harness.
 *
 * @param string $capability Capability name.
 *
 * @return bool
 */
function current_user_can( string $capability ): bool {
	if ( isset( $GLOBALS['geob_test_can'] ) && is_array( $GLOBALS['geob_test_can'] ) ) {
		return ! empty( $GLOBALS['geob_test_can'][ $capability ] );
	}

	return true;
}

/**
 * Builds an admin URL.
 *
 * @param string $path Optional path.
 *
 * @return string
 */
function admin_url( string $path = '' ): string {
	return 'http://example.test/wp-admin/' . ltrim( $path, '/' );
}

/**
 * Returns the plugin basename.
 *
 * @param string $file File path.
 *
 * @return string
 */
function plugin_basename( string $file ): string {
	return 'geo-block/geo-block.php';
}

/**
 * Formats a byte size.
 *
 * @param int|float $bytes     Byte count.
 * @param int       $decimals  Decimals.
 *
 * @return string
 */
function size_format( $bytes, int $decimals = 0 ): string {
	return number_format( (float) $bytes, $decimals ) . ' B';
}

/**
 * Returns a human readable time difference.
 *
 * @param int $from Timestamp.
 * @param int $to   Timestamp.
 *
 * @return string
 */
function human_time_diff( int $from, int $to = 0 ): string {
	return '1 min';
}

/**
 * Returns the editable roles.
 *
 * @return array<string, array<string, mixed>>
 */
function get_editable_roles(): array {
	return array(
		'administrator' => array(
			'name'         => 'Administrator',
			'capabilities' => array(
				'manage_options' => true,
				'edit_posts'     => true,
				'read'           => true,
			),
		),
		'shop_manager'  => array(
			'name'         => 'Shop manager',
			'capabilities' => array(
				'manage_woocommerce' => true,
				'read'               => true,
			),
		),
	);
}

/**
 * Shared implementation of checked() and selected().
 *
 * @param mixed  $helper  User supplied value.
 * @param mixed  $current Value to compare with.
 * @param bool   $echo    Whether to print the attribute.
 * @param string $type    Attribute name.
 *
 * @return string
 */
function geob_test_checked_helper( mixed $helper, mixed $current, bool $echo, string $type ): string {
	$result = ( (string) $helper === (string) $current ) ? ' ' . $type . '="' . $type . '"' : '';

	if ( $echo ) {
		echo $result; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	return $result;
}

/**
 * Outputs the checked attribute.
 *
 * @param mixed $checked Value to compare.
 * @param mixed $current Value to compare with.
 * @param bool  $echo    Whether to print.
 *
 * @return string
 */
function checked( mixed $checked, mixed $current = true, bool $echo = true ): string {
	return geob_test_checked_helper( $checked, $current, $echo, 'checked' );
}

/**
 * Outputs the selected attribute.
 *
 * @param mixed $selected Value to compare.
 * @param mixed $current  Value to compare with.
 * @param bool  $echo     Whether to print.
 *
 * @return string
 */
function selected( mixed $selected, mixed $current = true, bool $echo = true ): string {
	return geob_test_checked_helper( $selected, $current, $echo, 'selected' );
}

/**
 * Translates a string (identity in tests).
 *
 * @param string $text   Text.
 * @param string $domain Text domain.
 *
 * @return string
 */
function __( string $text, string $domain = 'default' ): string {
	return $text;
}

/**
 * Translates and escapes HTML (identity in tests).
 *
 * @param string $text   Text.
 * @param string $domain Text domain.
 *
 * @return string
 */
function esc_html__( string $text, string $domain = 'default' ): string {
	return $text;
}

/**
 * Translates and escapes an attribute (identity in tests).
 *
 * @param string $text   Text.
 * @param string $domain Text domain.
 *
 * @return string
 */
function esc_attr__( string $text, string $domain = 'default' ): string {
	return $text;
}

/**
 * Translates and prints escaped HTML.
 *
 * @param string $text   Text.
 * @param string $domain Text domain.
 *
 * @return void
 */
function esc_html_e( string $text, string $domain = 'default' ): void {
	echo esc_html( $text );
}

/**
 * Escapes HTML.
 *
 * @param string $text Text.
 *
 * @return string
 */
function esc_html( string $text ): string {
	return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
}

/**
 * Escapes an HTML attribute.
 *
 * @param string $text Text.
 *
 * @return string
 */
function esc_attr( string $text ): string {
	return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
}

/**
 * Escapes textarea content.
 *
 * @param string $text Text.
 *
 * @return string
 */
function esc_textarea( string $text ): string {
	return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
}

/**
 * Escapes a URL for output.
 *
 * @param string $url URL.
 *
 * @return string
 */
function esc_url( string $url ): string {
	return htmlspecialchars( $url, ENT_QUOTES, 'UTF-8' );
}

/**
 * Registers a stylesheet without output.
 *
 * @param string             $handle Handle.
 * @param string             $src    Source.
 * @param array<int, string> $deps   Dependencies.
 * @param string|bool|null   $ver    Version.
 *
 * @return void
 */
function wp_enqueue_style( string $handle, string $src = '', array $deps = array(), string|bool|null $ver = false ): void {}

/**
 * Registers a script without output.
 *
 * @param string             $handle Handle.
 * @param string             $src    Source.
 * @param array<int, string> $deps   Dependencies.
 * @param string|bool|null   $ver    Version.
 * @param bool               $footer Whether to load in footer.
 *
 * @return void
 */
function wp_enqueue_script( string $handle, string $src = '', array $deps = array(), string|bool|null $ver = false, bool $footer = false ): void {}

/**
 * Attaches data to a script without output.
 *
 * @param string               $handle Handle.
 * @param string               $name   Global variable name.
 * @param array<string, mixed> $data   Data.
 *
 * @return void
 */
function wp_localize_script( string $handle, string $name, array $data ): void {}

/**
 * Outputs a nonce field.
 *
 * @param string $action  Nonce action.
 * @param string $name    Field name.
 * @param bool   $referer Whether to include referer.
 * @param bool   $display Whether to echo.
 *
 * @return string
 */
function wp_nonce_field( string $action = '-1', string $name = '_wpnonce', bool $referer = true, bool $display = true ): string {
	unset( $referer );
	$field = '<input type="hidden" name="' . esc_attr( $name ) . '" value="nonce-' . esc_attr( $action ) . '" />';

	if ( $display ) {
		echo $field; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	return $field;
}

/**
 * Verifies an admin nonce.
 *
 * @param string $action Nonce action.
 *
 * @return int|false
 */
function check_admin_referer( string $action = '-1' ): int|false {
	$GLOBALS['geob_test_checked_nonce'][] = $action;

	return 1;
}

/**
 * Stops execution with a message.
 *
 * @param string               $message Message.
 * @param string               $title   Title.
 * @param array<string, mixed> $args    Arguments.
 *
 * @return void
 */
function wp_die( string $message = '', string $title = '', array $args = array() ): void {
	unset( $title );
	$GLOBALS['geob_test_wp_die'] = array(
		'message' => $message,
		'code'    => $args['response'] ?? 500,
	);
}

/**
 * Safely redirects an admin request.
 *
 * @param string $location Target URL.
 * @param int    $status   Status.
 *
 * @return bool
 */
function wp_safe_redirect( string $location, int $status = 302 ): bool {
	$GLOBALS['geob_test_safe_redirect'] = array(
		'location' => $location,
		'status'   => $status,
	);

	return true;
}

/**
 * Returns pagination links.
 *
 * @param array<string, mixed>|string $args Arguments.
 *
 * @return string
 */
function paginate_links( array|string $args = '' ): string {
	unset( $args );

	return isset( $GLOBALS['geob_test_paginate_links'] ) ? (string) $GLOBALS['geob_test_paginate_links'] : '';
}

/**
 * Sanitises HTML for allowed post tags.
 *
 * @param string $content Content.
 *
 * @return string
 */
function wp_kses_post( string $content ): string {
	return $content;
}

if ( ! class_exists( 'WP_Error' ) ) {
	/**
	 * Minimal WP_Error replacement for unit tests.
	 */
	class WP_Error {

		/**
		 * Constructor.
		 *
		 * @param string $code    Error code.
		 * @param string $message Error message.
		 * @param mixed  $data    Error data.
		 */
		public function __construct(
			private string $code = '',
			private string $message = '',
			private mixed $data = ''
		) {}

		/**
		 * Returns the error code.
		 *
		 * @return string
		 */
		public function get_error_code(): string {
			return $this->code;
		}

		/**
		 * Returns the error message.
		 *
		 * @return string
		 */
		public function get_error_message(): string {
			return $this->message;
		}

		/**
		 * Returns the error data.
		 *
		 * @return mixed
		 */
		public function get_error_data(): mixed {
			return $this->data;
		}
	}
}
