<?php
/**
 * Access decision value.
 *
 * @package GeoBlock
 */

declare( strict_types = 1 );

namespace GeoBlock\Rules;

defined( 'ABSPATH' ) || exit;

/**
 * Result of evaluating the country rule for a request.
 */
enum Decision: string {

	/**
	 * The request may continue.
	 */
	case Allow = 'allow';

	/**
	 * The request must be blocked.
	 */
	case Block = 'block';

	/**
	 * The country could not be determined and the decision is deferred.
	 */
	case Unknown = 'unknown';
}
