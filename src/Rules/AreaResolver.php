<?php
/**
 * Request to protected area mapping.
 *
 * @package GeoBlock
 */

declare( strict_types = 1 );

namespace GeoBlock\Rules;

defined( 'ABSPATH' ) || exit;

/**
 * Picks exactly one protected area for a request.
 *
 * Order matters when flags overlap (admin-ajax is both admin and ajax, REST
 * may look like ajax to some detection helpers); the most specific handling
 * wins. Falls back to frontend, which is the safe default rule.
 */
final class AreaResolver {

	/**
	 * Resolves the area name for a request context.
	 *
	 * @param RequestContext $ctx Request flags.
	 *
	 * @return string One of rest, ajax, cron, login, admin, sitemap, feeds,
	 *                woocommerce or frontend.
	 */
	public static function resolve( RequestContext $ctx ): string {
		if ( $ctx->isRest ) {
			return 'rest';
		}

		if ( $ctx->isAjax ) {
			return 'ajax';
		}

		if ( $ctx->isCron ) {
			return 'cron';
		}

		if ( $ctx->isLogin ) {
			return 'login';
		}

		if ( $ctx->isAdmin ) {
			return 'admin';
		}

		if ( $ctx->isSitemap ) {
			return 'sitemap';
		}

		if ( $ctx->isFeed ) {
			return 'feeds';
		}

		if ( $ctx->isWooCommerce ) {
			return 'woocommerce';
		}

		return 'frontend';
	}
}
