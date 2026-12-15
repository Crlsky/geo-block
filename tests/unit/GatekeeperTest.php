<?php
/**
 * Gatekeeper unit tests.
 *
 * @package GeoBlock
 */

declare( strict_types = 1 );

namespace GeoBlock\Tests\Unit;

use GeoBlock\Http\Gatekeeper;
use GeoBlock\Rules\Decision;
use GeoBlock\Settings\Settings;
use PHPUnit\Framework\TestCase;

/**
 * Covers hook registration, ordered evaluation and request state.
 */
final class GatekeeperTest extends TestCase {

	/**
	 * Original server superglobal.
	 *
	 * @var array<string, mixed>
	 */
	private array $original_server = array();

	/**
	 * Resets options, hooks, filters and request globals.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->original_server = $_SERVER;

		geob_test_reset_options();
		update_option( Settings::OPTION, array( 'redirect_url' => 'http://example.test/' ) );
		Settings::flushCache();
		Gatekeeper::reset();

		$GLOBALS['geob_test_hooks']           = array();
		$GLOBALS['geob_test_hook_priorities'] = array();
		$GLOBALS['geob_test_filter_args']     = array();
		$GLOBALS['geob_test_filters']         = array();
		$GLOBALS['geob_test_actions']         = array();
		$GLOBALS['geob_test_can']             = array( 'manage_options' => true );
		$GLOBALS['geob_test_logged_in']       = false;

		$this->resetContextGlobals();
		$GLOBALS['pagenow']           = 'index.php';
		$_SERVER['REMOTE_ADDR']       = '8.8.8.8';
		$_SERVER['REQUEST_URI']       = '/';
		unset( $_SERVER['HTTP_USER_AGENT'] );
	}

	/**
	 * Restores globals after each test.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		$_SERVER = $this->original_server;

		Gatekeeper::reset();
		Settings::flushCache();
		$this->resetContextGlobals();
		unset( $GLOBALS['pagenow'], $GLOBALS['geob_test_can'] );

		$GLOBALS['geob_test_filters']         = array();
		$GLOBALS['geob_test_actions']         = array();
		$GLOBALS['geob_test_logged_in']       = false;
		$GLOBALS['geob_test_hooks']           = array();
		$GLOBALS['geob_test_hook_priorities'] = array();
		$GLOBALS['geob_test_filter_args']     = array();
	}

	/**
	 * Boot registers every hook with the documented priority.
	 *
	 * @return void
	 */
	public function test_boot_registers_hooks(): void {
		Gatekeeper::boot();

		$this->assertArrayHasKey( 'template_redirect', $GLOBALS['geob_test_hooks'] );
		$this->assertArrayHasKey( 'init', $GLOBALS['geob_test_hooks'] );
		$this->assertArrayHasKey( 'login_init', $GLOBALS['geob_test_hooks'] );
		$this->assertArrayHasKey( 'admin_init', $GLOBALS['geob_test_hooks'] );
		$this->assertArrayHasKey( 'rest_pre_dispatch', $GLOBALS['geob_test_hooks'] );

		$this->assertSame( array( 0 ), $GLOBALS['geob_test_hook_priorities']['template_redirect'] );
		$this->assertSame( array( 1 ), $GLOBALS['geob_test_hook_priorities']['init'] );
		$this->assertSame( array( 10 ), $GLOBALS['geob_test_hook_priorities']['login_init'] );
		$this->assertSame( array( 10 ), $GLOBALS['geob_test_hook_priorities']['admin_init'] );
		$this->assertSame( array( Gatekeeper::class, 'handleTemplateRedirect' ), $GLOBALS['geob_test_hooks']['template_redirect'][0] );
		$this->assertSame( array( Gatekeeper::class, 'handleInit' ), $GLOBALS['geob_test_hooks']['init'][0] );
		$this->assertSame( array( Gatekeeper::class, 'handleLogin' ), $GLOBALS['geob_test_hooks']['login_init'][0] );
		$this->assertSame( array( Gatekeeper::class, 'handleAdmin' ), $GLOBALS['geob_test_hooks']['admin_init'][0] );
		$this->assertSame( array( Gatekeeper::class, 'handleRest' ), $GLOBALS['geob_test_hooks']['rest_pre_dispatch'][0] );
		$this->assertSame( array( 1 ), $GLOBALS['geob_test_filter_args']['rest_pre_dispatch'] );
	}

	/**
	 * A blocked frontend request records full state and calls the responder.
	 *
	 * @return void
	 */
	public function test_blocked_frontend_records_state(): void {
		$this->forceCountry( 'DE' );

		Gatekeeper::handleTemplateRedirect();

		$this->assertSame( Decision::Block, Gatekeeper::decision() );
		$this->assertSame( 'frontend', Gatekeeper::area() );
		$this->assertSame( '8.8.8.8', Gatekeeper::ip() );
		$this->assertSame( 'DE', Gatekeeper::country() );
		$this->assertSame( 'blocked', Gatekeeper::reason() );
		$this->assertSame( '/', Gatekeeper::requestUri() );
	}

	/**
	 * An allowed frontend request leaves the state as Allow and emits nothing.
	 *
	 * @return void
	 */
	public function test_allowed_frontend(): void {
		$this->forceCountry( 'PL' );

		Gatekeeper::handleTemplateRedirect();

		$this->assertSame( Decision::Allow, Gatekeeper::decision() );
		$this->assertSame( 'frontend', Gatekeeper::area() );
		$this->assertSame( 'PL', Gatekeeper::country() );
		$this->assertNull( Gatekeeper::reason() );
		$this->assertSame( array(), $GLOBALS['geob_test_actions'] );
	}

	/**
	 * Blocked REST requests return a WP_Error 403 instead of redirecting.
	 *
	 * @return void
	 */
	public function test_rest_blocked_returns_wp_error(): void {
		$this->forceCountry( 'DE' );

		$result = Gatekeeper::handleRest( 'original' );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'geob_blocked', $result->get_error_code() );
		$this->assertSame( array( 'status' => 403 ), $result->get_error_data() );
		$this->assertSame( 'Access restricted by geographic location.', $result->get_error_message() );
		$this->assertSame( Decision::Block, Gatekeeper::decision() );
		$this->assertSame( 'rest', Gatekeeper::area() );
		$this->assertSame( 'DE', Gatekeeper::country() );
		$this->assertSame( array(), $GLOBALS['geob_test_actions'] );
	}

	/**
	 * Allowed REST requests return the original dispatch result.
	 *
	 * @return void
	 */
	public function test_rest_allowed_returns_original_result(): void {
		$this->forceCountry( 'PL' );

		$this->assertSame( 'original', Gatekeeper::handleRest( 'original' ) );
		$this->assertSame( Decision::Allow, Gatekeeper::decision() );
		$this->assertSame( 'rest', Gatekeeper::area() );
	}

	/**
	 * A disabled area allows the request without any GeoIP or bypass work.
	 *
	 * @return void
	 */
	public function test_disabled_area_skips_lookup(): void {
		$this->settings( array( 'areas' => array( 'rest' => false ) ) );

		$lookups = 0;
		$this->forceCountryWithCounter( 'DE', $lookups );

		$bypass_calls = 0;
		$GLOBALS['geob_test_filters']['geob_bypass'][] = static function () use ( &$bypass_calls ): bool {
			++$bypass_calls;

			return false;
		};

		$this->assertSame( 'original', Gatekeeper::handleRest( 'original' ) );
		$this->assertSame( 0, $lookups );
		$this->assertSame( 0, $bypass_calls );
		$this->assertSame( Decision::Allow, Gatekeeper::decision() );
		$this->assertSame( 'rest', Gatekeeper::area() );
		$this->assertNull( Gatekeeper::country() );
		$this->assertSame( array(), $GLOBALS['geob_test_actions'] );
	}

	/**
	 * A disabled plugin performs no lookup and no bypass check.
	 *
	 * @return void
	 */
	public function test_disabled_plugin_skips_everything(): void {
		$this->settings( array( 'enabled' => false ) );

		$lookups = 0;
		$this->forceCountryWithCounter( 'DE', $lookups );

		$bypass_calls = 0;
		$GLOBALS['geob_test_filters']['geob_bypass'][] = static function () use ( &$bypass_calls ): bool {
			++$bypass_calls;

			return false;
		};

		Gatekeeper::handleTemplateRedirect();

		$this->assertSame( 0, $lookups );
		$this->assertSame( 0, $bypass_calls );
		$this->assertSame( Decision::Allow, Gatekeeper::decision() );
		$this->assertNull( Gatekeeper::country() );
		$this->assertSame( array(), $GLOBALS['geob_test_actions'] );
	}

	/**
	 * A missing IP uses the fail mode and records unknown_country when blocked.
	 *
	 * @return void
	 */
	public function test_missing_ip_uses_fail_mode(): void {
		unset( $_SERVER['REMOTE_ADDR'] );

		$lookups = 0;
		$this->forceCountryWithCounter( 'DE', $lookups );

		Gatekeeper::handleTemplateRedirect();

		$this->assertSame( 0, $lookups );
		$this->assertNull( Gatekeeper::ip() );
		$this->assertSame( Decision::Allow, Gatekeeper::decision() );
		$this->assertNull( Gatekeeper::reason() );
		$this->assertSame( array(), $GLOBALS['geob_test_actions'] );

		Gatekeeper::reset();
		$GLOBALS['geob_test_actions'] = array();
		$this->settings( array( 'fail_mode' => 'closed' ) );

		Gatekeeper::handleTemplateRedirect();

		$this->assertSame( Decision::Block, Gatekeeper::decision() );
		$this->assertSame( 'unknown_country', Gatekeeper::reason() );	}

	/**
	 * fail_mode=closed blocks a private IP with unknown_country reason.
	 *
	 * @return void
	 */
	public function test_fail_closed_blocks_unknown_country(): void {
		$this->settings( array( 'fail_mode' => 'closed' ) );
		$_SERVER['REMOTE_ADDR'] = '192.168.1.1';

		Gatekeeper::handleTemplateRedirect();

		$this->assertSame( Decision::Block, Gatekeeper::decision() );
		$this->assertSame( 'unknown_country', Gatekeeper::reason() );
		$this->assertNull( Gatekeeper::country() );
		$this->assertSame( '192.168.1.1', Gatekeeper::ip() );	}

	/**
	 * A missing database maps to the db_missing log reason.
	 *
	 * @return void
	 */
	public function test_missing_database_reason_is_db_missing(): void {
		$this->settings( array( 'fail_mode' => 'closed' ) );

		Gatekeeper::handleTemplateRedirect();

		$this->assertSame( Decision::Block, Gatekeeper::decision() );
		$this->assertSame( 'db_missing', Gatekeeper::reason() );
		$this->assertNull( Gatekeeper::country() );
	}

	/**
	 * The geob_bypass filter short-circuits before the country lookup.
	 *
	 * @return void
	 */
	public function test_bypass_filter_skips_lookup(): void {
		$lookups = 0;
		$this->forceCountryWithCounter( 'DE', $lookups );

		$GLOBALS['geob_test_filters']['geob_bypass'][] = static fn (): bool => true;

		Gatekeeper::handleTemplateRedirect();

		$this->assertSame( 0, $lookups );
		$this->assertSame( Decision::Allow, Gatekeeper::decision() );
		$this->assertNull( Gatekeeper::country() );
		$this->assertSame( array(), $GLOBALS['geob_test_actions'] );
	}

	/**
	 * Search engine bots bypass while the switch is enabled.
	 *
	 * @return void
	 */
	public function test_search_bot_bypass_skips_lookup(): void {
		$lookups = 0;
		$this->forceCountryWithCounter( 'DE', $lookups );
		$_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 (compatible; Googlebot/2.1)';

		Gatekeeper::handleTemplateRedirect();

		$this->assertSame( 0, $lookups );
		$this->assertSame( Decision::Allow, Gatekeeper::decision() );
		$this->assertNull( Gatekeeper::country() );
	}

	/**
	 * With the bot switch off, the same User-Agent is blocked.
	 *
	 * @return void
	 */
	public function test_search_bot_bypass_can_be_disabled(): void {
		$this->settings( array( 'bypass' => array( 'search_bots' => false ) ) );
		$this->forceCountry( 'DE' );
		$_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 (compatible; Googlebot/2.1)';

		Gatekeeper::handleTemplateRedirect();

		$this->assertSame( Decision::Block, Gatekeeper::decision() );
		$this->assertSame( 'DE', Gatekeeper::country() );
		$this->assertSame( 'blocked', Gatekeeper::reason() );
	}

	/**
	 * A logged in admin bypasses before the lookup.
	 *
	 * @return void
	 */
	public function test_logged_in_bypass_skips_lookup(): void {
		$lookups = 0;
		$this->forceCountryWithCounter( 'DE', $lookups );

		$GLOBALS['geob_test_logged_in'] = true;
		$GLOBALS['geob_test_can']       = array( 'manage_options' => true );

		Gatekeeper::handleTemplateRedirect();

		$this->assertSame( 0, $lookups );
		$this->assertSame( Decision::Allow, Gatekeeper::decision() );
		$this->assertNull( Gatekeeper::country() );
	}

	/**
	 * A trusted IP bypasses before the lookup.
	 *
	 * @return void
	 */
	public function test_trusted_ip_bypass_skips_lookup(): void {
		$this->settings( array( 'bypass' => array( 'trusted_ips' => array( '8.8.8.0/24' ) ) ) );

		$lookups = 0;
		$this->forceCountryWithCounter( 'DE', $lookups );

		Gatekeeper::handleTemplateRedirect();

		$this->assertSame( 0, $lookups );
		$this->assertSame( Decision::Allow, Gatekeeper::decision() );
		$this->assertNull( Gatekeeper::country() );
	}

	/**
	 * init handles only AJAX and cron requests.
	 *
	 * @return void
	 */
	public function test_init_only_enforces_ajax_and_cron(): void {
		$lookups = 0;
		$this->forceCountryWithCounter( 'DE', $lookups );

		Gatekeeper::handleInit();

		$this->assertSame( 0, $lookups );
		$this->assertNull( Gatekeeper::decision() );

		Gatekeeper::reset();
		$GLOBALS['geob_test_actions'] = array();
		$GLOBALS['geob_test_is_admin'] = true;
		$GLOBALS['geob_test_is_ajax']  = true;

		Gatekeeper::handleInit();

		$this->assertSame( Decision::Block, Gatekeeper::decision() );
		$this->assertSame( 'ajax', Gatekeeper::area() );

		Gatekeeper::reset();
		$GLOBALS['geob_test_actions']  = array();
		$GLOBALS['geob_test_is_admin'] = false;
		$GLOBALS['geob_test_is_ajax']  = false;
		$GLOBALS['geob_test_is_cron']  = true;

		Gatekeeper::handleInit();

		$this->assertSame( Decision::Block, Gatekeeper::decision() );
		$this->assertSame( 'cron', Gatekeeper::area() );
	}

	/**
	 * The geob_decision filter can force a block for an otherwise allowed request.
	 *
	 * @return void
	 */
	public function test_decision_filter_can_block_allowed_country(): void {
		$this->forceCountry( 'PL' );
		$GLOBALS['geob_test_filters']['geob_decision'][] = static function ( Decision $decision, string $area ): Decision {
			unset( $decision, $area );

			return Decision::Block;
		};

		Gatekeeper::handleTemplateRedirect();

		$this->assertSame( Decision::Block, Gatekeeper::decision() );
		$this->assertSame( 'PL', Gatekeeper::country() );
		$this->assertSame( 'blocked', Gatekeeper::reason() );
	}

	/**
	 * The geob_decision filter can allow an otherwise blocked request.
	 *
	 * @return void
	 */
	public function test_decision_filter_can_allow_blocked_country(): void {
		$this->forceCountry( 'DE' );
		$GLOBALS['geob_test_filters']['geob_decision'][] = static function ( Decision $decision, string $area ): Decision {
			unset( $decision, $area );

			return Decision::Allow;
		};

		Gatekeeper::handleTemplateRedirect();

		$this->assertSame( Decision::Allow, Gatekeeper::decision() );
		$this->assertSame( 'DE', Gatekeeper::country() );
		$this->assertNull( Gatekeeper::reason() );
	}

	/**
	 * login_init and admin_init enforce their own areas.
	 *
	 * @return void
	 */
	public function test_login_and_admin_handlers(): void {
		$this->forceCountry( 'DE' );

		Gatekeeper::handleLogin();

		$this->assertSame( 'login', Gatekeeper::area() );
		$this->assertSame( Decision::Block, Gatekeeper::decision() );

		Gatekeeper::reset();
		$GLOBALS['geob_test_actions'] = array();

		Gatekeeper::handleAdmin();

		$this->assertSame( 'admin', Gatekeeper::area() );
		$this->assertSame( Decision::Block, Gatekeeper::decision() );
	}

	/**
	 * Updates the stored settings and flushes the settings cache.
	 *
	 * @param array<string, mixed> $overrides Partial settings array.
	 *
	 * @return void
	 */
	private function settings( array $overrides ): void {
		update_option( Settings::OPTION, array_merge( array( 'redirect_url' => 'http://example.test/' ), $overrides ) );
		Settings::flushCache();
	}

	/**
	 * Forces the resolved country through the public filter.
	 *
	 * @param string|null $country Country code to return.
	 *
	 * @return void
	 */
	private function forceCountry( ?string $country ): void {
		$GLOBALS['geob_test_filters']['geob_resolved_country'][] = static function ( ?string $current, string $ip ) use ( $country ): ?string {
			unset( $current, $ip );

			return $country;
		};
	}

	/**
	 * Forces the country and counts how often the resolver filter runs.
	 *
	 * @param string|null $country Country code to return.
	 * @param int         $count   Counter incremented on every call.
	 *
	 * @return void
	 */
	private function forceCountryWithCounter( ?string $country, int &$count ): void {
		$GLOBALS['geob_test_filters']['geob_resolved_country'][] = static function ( ?string $current, string $ip ) use ( $country, &$count ): ?string {
			unset( $current, $ip );
			++$count;

			return $country;
		};
	}

	/**
	 * Clears request classification globals.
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
		) as $key ) {
			$GLOBALS[ $key ] = false;
		}

		$GLOBALS['geob_test_sitemap'] = '';
	}
}
