<?php
/**
 * Request context builder tests.
 *
 * @package GeoBlock
 */

declare( strict_types = 1 );

namespace GeoBlock\Tests\Unit;

use GeoBlock\Rules\RequestContext;
use PHPUnit\Framework\TestCase;

/**
 * Covers mapping of WordPress request flags into RequestContext.
 */
final class RequestContextTest extends TestCase {

	/**
	 * Original REQUEST_URI value.
	 *
	 * @var string|null
	 */
	private ?string $original_uri = null;

	/**
	 * Resets context globals.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->original_uri = isset( $_SERVER['REQUEST_URI'] ) && is_string( $_SERVER['REQUEST_URI'] )
			? $_SERVER['REQUEST_URI']
			: null;

		$this->resetContextGlobals();
		unset( $GLOBALS['pagenow'], $_SERVER['REQUEST_URI'] );
	}

	/**
	 * Restores globals after the test.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		$this->resetContextGlobals();
		unset( $GLOBALS['pagenow'] );

		if ( null === $this->original_uri ) {
			unset( $_SERVER['REQUEST_URI'] );
		} else {
			$_SERVER['REQUEST_URI'] = $this->original_uri;
		}
	}

	/**
	 * The default request has no flags and an empty URI.
	 *
	 * @return void
	 */
	public function test_default_context(): void {
		$ctx = RequestContext::fromWordPress();

		$this->assertFalse( $ctx->isAdmin );
		$this->assertFalse( $ctx->isAjax );
		$this->assertFalse( $ctx->isRest );
		$this->assertFalse( $ctx->isCron );
		$this->assertFalse( $ctx->isLogin );
		$this->assertFalse( $ctx->isFeed );
		$this->assertFalse( $ctx->isSitemap );
		$this->assertFalse( $ctx->isWooCommerce );
		$this->assertSame( '', $ctx->requestUri );
	}

	/**
	 * Admin, ajax, cron, login and feed flags are read from WordPress.
	 *
	 * @return void
	 */
	public function test_wordpress_flags(): void {
		$GLOBALS['geob_test_is_admin'] = true;
		$GLOBALS['pagenow']            = 'wp-login.php';
		$_SERVER['REQUEST_URI']        = '/wp-login.php?action=login';

		$ctx = RequestContext::fromWordPress();

		$this->assertTrue( $ctx->isAdmin );
		$this->assertTrue( $ctx->isLogin );
		$this->assertSame( '/wp-login.php?action=login', $ctx->requestUri );

		$this->resetContextGlobals();
		$GLOBALS['geob_test_is_ajax'] = true;
		$GLOBALS['geob_test_is_cron'] = true;
		$GLOBALS['geob_test_is_feed'] = true;

		$ctx = RequestContext::fromWordPress();

		$this->assertTrue( $ctx->isAjax );
		$this->assertTrue( $ctx->isCron );
		$this->assertTrue( $ctx->isFeed );
	}

	/**
	 * Sitemap is detected via query var or conditional tag.
	 *
	 * @return void
	 */
	public function test_sitemap_detection(): void {
		$GLOBALS['geob_test_sitemap'] = '1';

		$this->assertTrue( RequestContext::fromWordPress()->isSitemap );

		$GLOBALS['geob_test_sitemap'] = '';
		$this->resetContextGlobals();
		$GLOBALS['geob_test_is_sitemap'] = true;

		$this->assertTrue( RequestContext::fromWordPress()->isSitemap );
	}

	/**
	 * WooCommerce pages set the WooCommerce flag.
	 *
	 * @return void
	 */
	public function test_woocommerce_detection(): void {
		$GLOBALS['geob_test_is_cart'] = true;

		$this->assertTrue( RequestContext::fromWordPress()->isWooCommerce );

		$this->resetContextGlobals();
		$GLOBALS['geob_test_is_account_page'] = true;

		$this->assertTrue( RequestContext::fromWordPress()->isWooCommerce );
	}

	/**
	 * Clears the context-related globals.
	 *
	 * @return void
	 */
	private function resetContextGlobals(): void {
		foreach ( array(
			'geob_test_is_admin',
			'geob_test_is_ajax',
			'geob_test_is_cron',
			'geob_test_is_feed',
			'geob_test_is_sitemap',
			'geob_test_is_woocommerce',
			'geob_test_is_cart',
			'geob_test_is_checkout',
			'geob_test_is_account_page',
			'geob_test_sitemap',
		) as $key ) {
			$GLOBALS[ $key ] = false;
		}
	}
}
