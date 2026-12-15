<?php
/**
 * Area resolver unit tests.
 *
 * @package GeoBlock
 */

declare( strict_types = 1 );

namespace GeoBlock\Tests\Unit;

use GeoBlock\Rules\AreaResolver;
use GeoBlock\Rules\RequestContext;
use PHPUnit\Framework\TestCase;

/**
 * Covers area mapping and priority between overlapping request flags.
 */
final class AreaResolverTest extends TestCase {

	/**
	 * No flags classifies the request as frontend.
	 *
	 * @return void
	 */
	public function test_frontend_is_default(): void {
		$this->assertSame( 'frontend', AreaResolver::resolve( new RequestContext() ) );
		$this->assertSame(
			'frontend',
			AreaResolver::resolve( new RequestContext( false, false, false, false, false, false, false, false, '/hello/' ) )
		);
	}

	/**
	 * Each flag maps to its own area name.
	 *
	 * @return void
	 */
	public function test_each_flag_maps_to_area(): void {
		$map = array(
			'isRest'        => 'rest',
			'isAjax'        => 'ajax',
			'isCron'        => 'cron',
			'isLogin'       => 'login',
			'isAdmin'       => 'admin',
			'isSitemap'     => 'sitemap',
			'isFeed'        => 'feeds',
			'isWooCommerce' => 'woocommerce',
		);

		foreach ( $map as $flag => $area ) {
			$ctx = new RequestContext( ...array( $flag => true ) );

			$this->assertSame( $area, AreaResolver::resolve( $ctx ), $flag );
		}
	}

	/**
	 * Priority follows rest -> ajax -> cron -> login -> admin -> sitemap -> feeds -> woo.
	 *
	 * @return void
	 */
	public function test_priority_order(): void {
		$cases = array(
			array(
				array(
					'isRest'        => true,
					'isAjax'        => true,
					'isAdmin'       => true,
					'isWooCommerce' => true,
				),
				'rest',
			),
			array(
				array(
					'isAjax'  => true,
					'isAdmin' => true,
				),
				'ajax',
			),
			array(
				array(
					'isCron'  => true,
					'isLogin' => true,
				),
				'cron',
			),
			array(
				array(
					'isLogin' => true,
					'isAdmin' => true,
				),
				'login',
			),
			array(
				array(
					'isAdmin'   => true,
					'isSitemap' => true,
				),
				'admin',
			),
			array(
				array(
					'isSitemap'     => true,
					'isFeed'        => true,
					'isWooCommerce' => true,
				),
				'sitemap',
			),
			array(
				array(
					'isFeed'        => true,
					'isWooCommerce' => true,
				),
				'feeds',
			),
			array(
				array(
					'isWooCommerce' => true,
					'isAdmin'       => false,
				),
				'woocommerce',
			),
		);

		foreach ( $cases as $index => $case ) {
			$this->assertSame( $case[1], AreaResolver::resolve( new RequestContext( ...$case[0] ) ), (string) $index );
		}
	}

	/**
	 * REST wins even when ajax and admin flags are also set.
	 *
	 * @return void
	 */
	public function test_rest_wins_over_ajax(): void {
		$this->assertSame(
			'rest',
			AreaResolver::resolve(
				new RequestContext(
					isAdmin: true,
					isAjax: true,
					isRest: true,
					isWooCommerce: true,
					requestUri: '/wp-json/wp/v2/posts'
				)
			)
		);
	}
}
