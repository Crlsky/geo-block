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
}
