<?php
/**
 * Request classification flags.
 *
 * @package GeoBlock
 */

declare( strict_types = 1 );

namespace GeoBlock\Rules;

defined( 'ABSPATH' ) || exit;

/**
 * Immutable snapshot of the request facts needed to pick a protected area.
 *
 * Flags are gathered from WordPress in the gatekeeper so the resolver stays a
 * pure function that can be unit tested without bootstrapping WordPress.
 */
final class RequestContext {

	/**
	 * Constructor.
	 *
	 * @param bool   $isAdmin       Whether this is a wp-admin request.
	 * @param bool   $isAjax        Whether this is an admin-ajax request.
	 * @param bool   $isRest        Whether this is a REST API request.
	 * @param bool   $isCron        Whether this is a wp-cron request.
	 * @param bool   $isLogin       Whether this is a wp-login.php request.
	 * @param bool   $isFeed        Whether this is a feed request.
	 * @param bool   $isSitemap     Whether this is a sitemap request.
	 * @param bool   $isWooCommerce Whether this is a WooCommerce request.
	 * @param string $requestUri    Request URI.
	 */
	public function __construct(
		public readonly bool $isAdmin = false,
		public readonly bool $isAjax = false,
		public readonly bool $isRest = false,
		public readonly bool $isCron = false,
		public readonly bool $isLogin = false,
		public readonly bool $isFeed = false,
		public readonly bool $isSitemap = false,
		public readonly bool $isWooCommerce = false,
		public readonly string $requestUri = ''
	) {}

	/**
	 * Builds a context snapshot from the current WordPress request.
	 *
	 * Conditional tags such as WooCommerce and feeds are only available once
	 * the query is parsed; callers on earlier hooks get the flags that are
	 * meaningful at that point and AreaResolver picks the matching area.
	 *
	 * @return self
	 */
	public static function fromWordPress(): self {
		$pagenow = isset( $GLOBALS['pagenow'] ) && is_string( $GLOBALS['pagenow'] )
			? $GLOBALS['pagenow']
			: '';

		$request_uri = '';

		if ( isset( $_SERVER['REQUEST_URI'] ) && is_string( $_SERVER['REQUEST_URI'] ) ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Kept raw for same-host redirect comparison and logging; never output here.
			$request_uri = wp_unslash( $_SERVER['REQUEST_URI'] );
		}

		$is_sitemap = '' !== (string) get_query_var( 'sitemap' );

		if ( ! $is_sitemap && function_exists( 'is_sitemap' ) ) {
			$is_sitemap = is_sitemap();
		}

		$is_woocommerce = false;

		if ( function_exists( 'is_woocommerce' ) ) {
			$is_woocommerce = is_woocommerce()
				|| ( function_exists( 'is_cart' ) && is_cart() )
				|| ( function_exists( 'is_checkout' ) && is_checkout() )
				|| ( function_exists( 'is_account_page' ) && is_account_page() );
		}

		return new self(
			isAdmin: is_admin(),
			isAjax: wp_doing_ajax(),
			isRest: defined( 'REST_REQUEST' ) && (bool) REST_REQUEST,
			isCron: wp_doing_cron(),
			isLogin: 'wp-login.php' === $pagenow,
			isFeed: is_feed(),
			isSitemap: $is_sitemap,
			isWooCommerce: $is_woocommerce,
			requestUri: $request_uri
		);
	}
}
