<?php
/**
 * Minimal WP-CLI stubs for unit tests.
 *
 * @package GeoBlock
 */

declare( strict_types = 1 );

namespace WP_CLI\Utils {

	if ( ! function_exists( __NAMESPACE__ . '\\format_items' ) ) {
		/**
		 * Records formatted CLI output instead of printing it.
		 *
		 * @param string               $format Output format.
		 * @param array<int, mixed>    $items  Rows.
		 * @param array<int, string>|string $fields Fields.
		 *
		 * @return void
		 */
		function format_items( string $format, array $items, array|string $fields ): void {
			$GLOBALS['geob_test_cli_format'][] = array(
				'format' => $format,
				'items'  => $items,
				'fields' => $fields,
			);
		}
	}
}

namespace {

	if ( ! class_exists( 'WP_CLI' ) ) {
		/**
		 * Minimal WP_CLI replacement for unit tests.
		 */
		class WP_CLI {

			/**
			 * Records command registration.
			 *
			 * @param string $name  Command name.
			 * @param string $class Command class.
			 *
			 * @return void
			 */
			public static function add_command( string $name, string $class ): void {
				$GLOBALS['geob_test_cli_commands'][] = array(
					'name'  => $name,
					'class' => $class,
				);
			}

			/**
			 * Records a line.
			 *
			 * @param string $message Message.
			 *
			 * @return void
			 */
			public static function line( string $message ): void {
				$GLOBALS['geob_test_cli_lines'][] = $message;
			}

			/**
			 * Records a success message.
			 *
			 * @param string $message Message.
			 *
			 * @return void
			 */
			public static function success( string $message ): void {
				$GLOBALS['geob_test_cli_success'][] = $message;
			}

			/**
			 * Records a warning.
			 *
			 * @param string $message Message.
			 *
			 * @return void
			 */
			public static function warning( string $message ): void {
				$GLOBALS['geob_test_cli_warnings'][] = $message;
			}

			/**
			 * Records an error.
			 *
			 * @param string $message Message.
			 *
			 * @return void
			 */
			public static function error( string $message ): void {
				$GLOBALS['geob_test_cli_errors'][] = $message;
			}

			/**
			 * Records a confirmation prompt.
			 *
			 * @param string               $question   Question.
			 * @param array<string, mixed> $assoc_args Associative args.
			 *
			 * @return void
			 */
			public static function confirm( string $question, array $assoc_args = array() ): void {
				$GLOBALS['geob_test_cli_confirm'][] = array(
					'question' => $question,
					'assoc'    => $assoc_args,
				);
			}
		}
	}
}
