<?php
/**
 * Request gatekeeper.
 *
 * @package GeoBlock
 */

declare( strict_types = 1 );

namespace GeoBlock\Http;

use GeoBlock\Geo\ClientIp;
use GeoBlock\Geo\CountryResolverInterface;
use GeoBlock\Geo\MaxMindResolver;
use GeoBlock\Rules\AreaResolver;
use GeoBlock\Rules\Decision;
use GeoBlock\Rules\RequestContext;
use GeoBlock\Rules\RuleEvaluator;
use GeoBlock\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Orchestrates the request lifecycle: area, IP, bypass, country, rule and action.
 *
 * Hook callbacks only classify the request and delegate to the shared
 * evaluation sequence, which runs in a fixed order so bypass checks never
 * pay for a database lookup and disabled areas never touch GeoIP at all.
 */
final class Gatekeeper {

	/**
	 * Client IP for the current request.
	 *
	 * @var string|null
	 */
	private static ?string $ip = null;

	/**
	 * Resolved country for the current request.
	 *
	 * @var string|null
	 */
	private static ?string $country = null;

	/**
	 * Protected area of the current request.
	 *
	 * @var string|null
	 */
	private static ?string $area = null;

	/**
	 * Decision for the current request.
	 *
	 * @var Decision|null
	 */
	private static ?Decision $decision = null;

	/**
	 * Block reason for the current request.
	 *
	 * @var string|null
	 */
	private static ?string $reason = null;

	/**
	 * Request URI of the current request.
	 *
	 * @var string
	 */
	private static string $request_uri = '';

	/**
	 * Country resolver shared for the current request.
	 *
	 * @var CountryResolverInterface|null
	 */
	private static ?CountryResolverInterface $resolver = null;

	/**
	 * Registers request hooks.
	 *
	 * @return void
	 */
	public static function boot(): void {
		add_action( 'template_redirect', array( self::class, 'handleTemplateRedirect' ), 0 );
		add_action( 'init', array( self::class, 'handleInit' ), 1 );
		add_action( 'login_init', array( self::class, 'handleLogin' ) );
		add_action( 'admin_init', array( self::class, 'handleAdmin' ) );
		add_filter( 'rest_pre_dispatch', array( self::class, 'handleRest' ), 10, 1 );
	}

	/**
	 * Handles frontend, WooCommerce, feed and sitemap requests.
	 *
	 * @return void
	 */
	public static function handleTemplateRedirect(): void {
		$context = self::context();

		self::enforce( AreaResolver::resolve( $context ) );
	}

	/**
	 * Handles AJAX and cron requests early, before any output.
	 *
	 * @return void
	 */
	public static function handleInit(): void {
		$context = self::context();
		$area    = AreaResolver::resolve( $context );

		if ( 'ajax' === $area || 'cron' === $area ) {
			self::enforce( $area );
		}
	}

	/**
	 * Handles the login screen.
	 *
	 * @return void
	 */
	public static function handleLogin(): void {
		self::enforce( 'login' );
	}

	/**
	 * Handles wp-admin requests.
	 *
	 * @return void
	 */
	public static function handleAdmin(): void {
		self::enforce( 'admin' );
	}

	/**
	 * Handles REST API requests.
	 *
	 * A blocked REST request never redirects: it returns a WP_Error 403 (D2).
	 *
	 * @param mixed $result Result passed to the rest_pre_dispatch filter.
	 *
	 * @return mixed
	 */
	public static function handleRest( mixed $result ): mixed {
		$decision = self::evaluate( 'rest' );

		if ( Decision::Allow === $decision ) {
			return $result;
		}

		return new \WP_Error(
			'geob_blocked',
			__( 'Access restricted by geographic location.', 'geo-block' ),
			array( 'status' => 403 )
		);
	}

	/**
	 * Returns the client IP recorded for the current request.
	 *
	 * @return string|null
	 */
	public static function ip(): ?string {
		return self::$ip;
	}

	/**
	 * Returns the country recorded for the current request.
	 *
	 * @return string|null
	 */
	public static function country(): ?string {
		return self::$country;
	}

	/**
	 * Returns the area recorded for the current request.
	 *
	 * @return string|null
	 */
	public static function area(): ?string {
		return self::$area;
	}

	/**
	 * Returns the decision recorded for the current request.
	 *
	 * @return Decision|null
	 */
	public static function decision(): ?Decision {
		return self::$decision;
	}

	/**
	 * Returns the block reason recorded for the current request.
	 *
	 * @return string|null
	 */
	public static function reason(): ?string {
		return self::$reason;
	}

	/**
	 * Returns the request URI recorded for the current request.
	 *
	 * @return string
	 */
	public static function requestUri(): string {
		return self::$request_uri;
	}

	/**
	 * Clears per request state, used by tests and long running processes.
	 *
	 * @return void
	 */
	public static function reset(): void {
		self::$ip          = null;
		self::$country     = null;
		self::$area        = null;
		self::$decision    = null;
		self::$reason      = null;
		self::$request_uri = '';
		self::$resolver    = null;
	}

	/**
	 * Evaluates the request and triggers the block response when needed.
	 *
	 * @param string $area Protected area name.
	 *
	 * @return void
	 */
	private static function enforce( string $area ): void {
		$decision = self::evaluate( $area );

		if ( Decision::Allow === $decision ) {
			return;
		}

		Responder::blocked( $area, self::$country, self::$reason ?? 'blocked' );
	}

	/**
	 * Runs the ordered decision sequence and records the request state.
	 *
	 * Order is part of the contract (task 07):
	 * enabled -> area -> IP -> bypass -> country -> rule.
	 *
	 * @param string $area Protected area name.
	 *
	 * @return Decision
	 */
	private static function evaluate( string $area ): Decision {
		self::$ip       = null;
		self::$country  = null;
		self::$area     = $area;
		self::$decision = Decision::Allow;
		self::$reason   = null;

		$context           = self::context();
		self::$request_uri = $context->requestUri;

		if ( ! Settings::enabled() ) {
			return Decision::Allow;
		}

		if ( ! Settings::area( $area ) ) {
			return Decision::Allow;
		}

		$ip       = ClientIp::get();
		self::$ip = $ip;

		if ( null === $ip ) {
			$decision       = RuleEvaluator::evaluate( null, Settings::mode(), Settings::countries(), Settings::failMode() );
			$decision       = self::applyDecisionFilter( $decision, $area );
			self::$decision = $decision;
			self::$reason   = Decision::Block === $decision ? 'unknown_country' : null;

			return $decision;
		}

		if ( BypassChecker::shouldBypass( $ip, $area ) ) {
			return Decision::Allow;
		}

		$resolver       = self::resolver();
		$country        = $resolver->resolve( $ip );
		$error          = $resolver->lastError();
		self::$country  = $country;
		$decision       = RuleEvaluator::evaluate( $country, Settings::mode(), Settings::countries(), Settings::failMode() );
		$decision       = self::applyDecisionFilter( $decision, $area );
		self::$decision = $decision;

		if ( Decision::Allow === $decision ) {
			return Decision::Allow;
		}

		self::$reason = null === $country
			? self::reasonForError( $error )
			: 'blocked';

		return $decision;
	}

	/**
	 * Applies the geob_decision filter with a type-safe fallback.
	 *
	 * @param Decision $decision Rule decision.
	 * @param string   $area     Protected area name.
	 *
	 * @return Decision
	 */
	private static function applyDecisionFilter( Decision $decision, string $area ): Decision {
		/**
		 * Filters the final decision for a request area.
		 *
		 * @param Decision $decision Rule decision.
		 * @param string   $area     Protected area name.
		 */
		$filtered = apply_filters( 'geob_decision', $decision, $area );

		return $filtered instanceof Decision ? $filtered : $decision;
	}

	/**
	 * Builds the request context from WordPress.
	 *
	 * @return RequestContext
	 */
	private static function context(): RequestContext {
		return RequestContext::fromWordPress();
	}

	/**
	 * Returns the shared country resolver, creating it lazily.
	 *
	 * @return CountryResolverInterface
	 */
	private static function resolver(): CountryResolverInterface {
		if ( null === self::$resolver ) {
			self::$resolver = new MaxMindResolver();
		}

		return self::$resolver;
	}

	/**
	 * Maps a resolver error to the log reason vocabulary.
	 *
	 * @param string|null $error Resolver lastError() value.
	 *
	 * @return string blocked, unknown_country or db_missing.
	 */
	private static function reasonForError( ?string $error ): string {
		if ( in_array( $error, array( 'db_missing', 'db_corrupt', 'vendor_missing' ), true ) ) {
			return 'db_missing';
		}

		return 'unknown_country';
	}
}
