<?php
/**
 * Country rule evaluation.
 *
 * @package GeoBlock
 */

declare( strict_types = 1 );

namespace GeoBlock\Rules;

defined( 'ABSPATH' ) || exit;

/**
 * Pure decision logic: country plus settings produce Allow or Block.
 *
 * Inputs are passed as arguments; the class never reads options, globals or
 * the request, which keeps the rule engine trivially unit testable.
 */
final class RuleEvaluator {

	/**
	 * Evaluates the access rule.
	 *
	 * Unknown or empty country is governed by the fail mode: open allows the
	 * request, closed blocks it. An unknown mode is treated as an allow list,
	 * the stricter default. An empty allow list therefore blocks everyone,
	 * while an empty block list allows everyone.
	 *
	 * @param string|null $country          Resolved ISO2 country code or null.
	 * @param string      $mode             Access mode: allow or block.
	 * @param string[]    $allowedOrBlocked  List of ISO2 codes for the mode.
	 * @param string      $failMode         Behaviour for unknown country: open or closed.
	 *
	 * @return Decision
	 */
	public static function evaluate( ?string $country, string $mode, array $allowedOrBlocked, string $failMode ): Decision {
		$country = null === $country ? '' : strtoupper( trim( $country ) );

		if ( '' === $country ) {
			return 'closed' === strtolower( trim( $failMode ) )
				? Decision::Block
				: Decision::Allow;
		}

		$listed = array();

		foreach ( $allowedOrBlocked as $code ) {
			if ( ! is_string( $code ) ) {
				continue;
			}

			$code = strtoupper( trim( $code ) );

			if ( '' !== $code ) {
				$listed[ $code ] = true;
			}
		}

		$in_list = isset( $listed[ $country ] );

		if ( 'block' === strtolower( trim( $mode ) ) ) {
			return $in_list ? Decision::Block : Decision::Allow;
		}

		return $in_list ? Decision::Allow : Decision::Block;
	}
}
