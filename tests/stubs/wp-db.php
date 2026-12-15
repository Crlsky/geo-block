<?php
/**
 * Minimal wpdb double for log unit tests.
 *
 * @package GeoBlock
 */

declare( strict_types = 1 );

/**
 * Records database calls and returns configurable results.
 */
class GeobTestWpdb {

	/**
	 * Table prefix.
	 *
	 * @var string
	 */
	public string $prefix = 'wp_';

	/**
	 * Recorded insert calls.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	public array $inserts = array();

	/**
	 * Recorded queries.
	 *
	 * @var array<int, string>
	 */
	public array $queries = array();

	/**
	 * Recorded get_results calls.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	public array $results_calls = array();

	/**
	 * Canned get_results return value.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	public array $results_return = array();

	/**
	 * Queue of get_results return values consumed before results_return.
	 *
	 * @var array<int, array<int, array<string, mixed>>>
	 */
	public array $results_queue = array();

	/**
	 * Canned get_var return value.
	 *
	 * @var mixed
	 */
	public mixed $var_return = 0;

	/**
	 * Canned query return value.
	 *
	 * @var mixed
	 */
	public mixed $query_return = 1;

	/**
	 * Returns a charset/collate SQL fragment.
	 *
	 * @return string
	 */
	public function get_charset_collate(): string {
		return 'DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci';
	}

	/**
	 * Records and returns an insert result.
	 *
	 * @param string               $table   Table name.
	 * @param array<string, mixed> $data    Row.
	 * @param array<int, string>   $formats Formats.
	 *
	 * @return int
	 */
	public function insert( string $table, array $data, array $formats = array() ): int {
		$this->inserts[] = array(
			'table'   => $table,
			'data'    => $data,
			'formats' => $formats,
		);

		return 1;
	}

	/**
	 * Records a prepared query and performs a simple interpolation.
	 *
	 * @param string $query Query with placeholders.
	 * @param mixed  ...$args Placeholder values.
	 *
	 * @return string
	 */
	public function prepare( string $query, mixed ...$args ): string {
		$index = 0;

		return (string) preg_replace_callback(
			'/%[dsf]/',
			static function ( array $match ) use ( $args, &$index ): string {
				unset( $match );
				$value = $args[ $index ] ?? '';
				++$index;

				return is_int( $value ) || is_float( $value ) ? (string) $value : "'" . addslashes( (string) $value ) . "'";
			},
			$query
		);
	}

	/**
	 * Records a results query.
	 *
	 * @param string $query Query.
	 * @param mixed  $output Output format.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function get_results( string $query, mixed $output = null ): array {
		unset( $output );
		$this->results_calls[] = array( 'query' => $query );

		if ( ! empty( $this->results_queue ) ) {
			return (array) array_shift( $this->results_queue );
		}

		return $this->results_return;
	}

	/**
	 * Records a scalar query.
	 *
	 * @param string $query Query.
	 *
	 * @return mixed
	 */
	public function get_var( string $query ): mixed {
		$this->queries[] = $query;

		return $this->var_return;
	}

	/**
	 * Records a write query.
	 *
	 * @param string $query Query.
	 *
	 * @return mixed
	 */
	public function query( string $query ): mixed {
		$this->queries[] = $query;

		return $this->query_return;
	}
}
