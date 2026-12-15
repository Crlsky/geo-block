<?php
/**
 * Rule evaluator unit tests.
 *
 * @package GeoBlock
 */

declare( strict_types = 1 );

namespace GeoBlock\Tests\Unit;

use GeoBlock\Rules\Decision;
use GeoBlock\Rules\RuleEvaluator;
use PHPUnit\Framework\TestCase;

/**
 * Covers allow/block lists, fail mode and input normalisation.
 */
final class RuleEvaluatorTest extends TestCase {

	/**
	 * Allow list permits listed countries and blocks the rest.
	 *
	 * @return void
	 */
	public function test_allow_mode(): void {
		$this->assertSame( Decision::Allow, RuleEvaluator::evaluate( 'PL', 'allow', array( 'PL' ), 'open' ) );
		$this->assertSame( Decision::Block, RuleEvaluator::evaluate( 'DE', 'allow', array( 'PL' ), 'open' ) );
		$this->assertSame( Decision::Block, RuleEvaluator::evaluate( 'DE', 'allow', array( 'PL' ), 'closed' ) );
	}

	/**
	 * Block list blocks listed countries and allows the rest.
	 *
	 * @return void
	 */
	public function test_block_mode(): void {
		$this->assertSame( Decision::Block, RuleEvaluator::evaluate( 'PL', 'block', array( 'PL' ), 'open' ) );
		$this->assertSame( Decision::Allow, RuleEvaluator::evaluate( 'DE', 'block', array( 'PL' ), 'open' ) );
		$this->assertSame( Decision::Allow, RuleEvaluator::evaluate( 'DE', 'block', array( 'PL' ), 'closed' ) );
	}

	/**
	 * Unknown country is controlled by the fail mode, not the list.
	 *
	 * @return void
	 */
	public function test_unknown_country_uses_fail_mode(): void {
		$this->assertSame( Decision::Allow, RuleEvaluator::evaluate( null, 'allow', array( 'PL' ), 'open' ) );
		$this->assertSame( Decision::Block, RuleEvaluator::evaluate( null, 'allow', array( 'PL' ), 'closed' ) );
		$this->assertSame( Decision::Allow, RuleEvaluator::evaluate( '', 'block', array( 'PL' ), 'open' ) );
		$this->assertSame( Decision::Block, RuleEvaluator::evaluate( '   ', 'block', array( 'PL' ), 'closed' ) );
		$this->assertSame( Decision::Allow, RuleEvaluator::evaluate( null, 'allow', array( 'PL' ), 'unexpected' ) );
	}

	/**
	 * Manual verification examples from the task description.
	 *
	 * @return void
	 */
	public function test_manual_verification_examples(): void {
		$this->assertSame( Decision::Block, RuleEvaluator::evaluate( 'DE', 'allow', array( 'PL' ), 'open' ) );
		$this->assertSame( Decision::Allow, RuleEvaluator::evaluate( null, 'allow', array( 'PL' ), 'open' ) );
		$this->assertSame( Decision::Block, RuleEvaluator::evaluate( null, 'allow', array( 'PL' ), 'closed' ) );
	}

	/**
	 * An empty allow list blocks everyone; an empty block list allows everyone.
	 *
	 * @return void
	 */
	public function test_empty_list_semantics(): void {
		$this->assertSame( Decision::Block, RuleEvaluator::evaluate( 'PL', 'allow', array(), 'open' ) );
		$this->assertSame( Decision::Allow, RuleEvaluator::evaluate( 'PL', 'block', array(), 'open' ) );
		$this->assertSame( Decision::Block, RuleEvaluator::evaluate( 'PL', 'allow', array( '', '  ' ), 'open' ) );
	}

	/**
	 * Country codes are compared case-insensitively after trimming.
	 *
	 * @return void
	 */
	public function test_case_and_whitespace_normalisation(): void {
		$this->assertSame( Decision::Allow, RuleEvaluator::evaluate( ' pl ', 'allow', array( 'pl' ), 'open' ) );
		$this->assertSame( Decision::Block, RuleEvaluator::evaluate( 'de', 'block', array( 'De' ), 'open' ) );
		$this->assertSame( Decision::Allow, RuleEvaluator::evaluate( 'DE', 'ALLOW', array( 'de' ), 'OPEN' ) );
		$this->assertSame( Decision::Block, RuleEvaluator::evaluate( 'PL', 'Block', array( 'pl' ), 'CLOSED' ) );
	}

	/**
	 * An unknown mode is treated as an allow list.
	 *
	 * @return void
	 */
	public function test_unknown_mode_defaults_to_allow_list(): void {
		$this->assertSame( Decision::Allow, RuleEvaluator::evaluate( 'PL', 'banana', array( 'PL' ), 'open' ) );
		$this->assertSame( Decision::Block, RuleEvaluator::evaluate( 'DE', 'banana', array( 'PL' ), 'open' ) );
		$this->assertSame( Decision::Block, RuleEvaluator::evaluate( 'PL', '', array(), 'open' ) );
	}

	/**
	 * Non-string entries in the list are ignored.
	 *
	 * @return void
	 */
	public function test_non_string_list_entries_are_ignored(): void {
		$list = array( null, 123, 'PL' );

		$this->assertSame( Decision::Allow, RuleEvaluator::evaluate( 'PL', 'allow', $list, 'open' ) );
		$this->assertSame( Decision::Block, RuleEvaluator::evaluate( 'DE', 'allow', $list, 'open' ) );
	}
}
