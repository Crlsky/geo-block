<?php
/**
 * Admin settings screen.
 *
 * @package GeoBlock
 */

declare( strict_types = 1 );

namespace GeoBlock\Admin;

use GeoBlock\Geo\CountryList;
use GeoBlock\Geo\DatabaseStatus;
use GeoBlock\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the Settings API page and renders the form.
 *
 * Every checkbox is paired with a hidden "0" input because the sanitizer
 * treats a missing key as "keep the current value": an unchecked box has to be
 * posted explicitly to be switched off.
 */
final class SettingsPage {

	/**
	 * Page slug under Settings.
	 */
	public const SLUG = 'geo-block';

	/**
	 * Settings API group name.
	 */
	public const GROUP = 'geob_settings_group';

	/**
	 * Option name used as the form field prefix.
	 */
	private const FIELD_PREFIX = 'geob_settings';

	/**
	 * Countries pinned at the top of the picker.
	 */
	private const POPULAR_COUNTRIES = array( 'PL', 'DE', 'CZ', 'SK', 'LT', 'UA', 'GB', 'US' );

	/**
	 * Capabilities suggested even when no editable role grants them.
	 */
	private const CORE_CAPABILITIES = array( 'manage_options', 'manage_woocommerce', 'edit_posts', 'read' );

	/**
	 * Wires the admin hooks.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'addMenu' ) );
		add_action( 'admin_init', array( self::class, 'registerSettings' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueueAssets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( GEOB_FILE ), array( self::class, 'actionLinks' ) );
	}

	/**
	 * Adds a Settings link on the plugins screen.
	 *
	 * @param array<string, string> $links Existing action links.
	 *
	 * @return array<string, string>
	 */
	public static function actionLinks( array $links ): array {
		$url = admin_url( 'options-general.php?page=' . self::SLUG );

		array_unshift(
			$links,
			sprintf(
				'<a href="%1$s">%2$s</a>',
				esc_url( $url ),
				esc_html__( 'Settings', 'geo-block' )
			)
		);

		return $links;
	}

	/**
	 * Registers the page under Settings.
	 *
	 * @return void
	 */
	public static function addMenu(): void {
		add_options_page(
			__( 'Geo Block', 'geo-block' ),
			__( 'Geo Block', 'geo-block' ),
			'manage_options',
			self::SLUG,
			array( self::class, 'render' )
		);
	}

	/**
	 * Registers the option, sections and fields.
	 *
	 * @return void
	 */
	public static function registerSettings(): void {
		register_setting(
			self::GROUP,
			Settings::OPTION,
			array(
				'type'              => 'array',
				'description'       => __( 'Geo Block settings.', 'geo-block' ),
				'sanitize_callback' => array( Settings::class, 'sanitizeCallback' ),
				'default'           => Settings::defaults(),
				'show_in_rest'      => false,
			)
		);

		add_settings_section(
			'geob_general',
			__( 'General', 'geo-block' ),
			array( self::class, 'renderGeneralSection' ),
			self::SLUG
		);
		add_settings_field( 'geob_enabled', __( 'Protection', 'geo-block' ), array( self::class, 'renderEnabled' ), self::SLUG, 'geob_general' );
		add_settings_field( 'geob_mode', __( 'Access mode', 'geo-block' ), array( self::class, 'renderMode' ), self::SLUG, 'geob_general' );
		add_settings_field( 'geob_countries', __( 'Countries', 'geo-block' ), array( self::class, 'renderCountries' ), self::SLUG, 'geob_general' );

		add_settings_section(
			'geob_response',
			__( 'Blocked response', 'geo-block' ),
			array( self::class, 'renderResponseSection' ),
			self::SLUG
		);
		add_settings_field( 'geob_redirect_url', __( 'Redirect target', 'geo-block' ), array( self::class, 'renderRedirectUrl' ), self::SLUG, 'geob_response' );
		add_settings_field( 'geob_fallback_status', __( 'Fallback status', 'geo-block' ), array( self::class, 'renderFallbackStatus' ), self::SLUG, 'geob_response' );

		add_settings_section(
			'geob_areas',
			__( 'Protected areas', 'geo-block' ),
			array( self::class, 'renderAreasSection' ),
			self::SLUG
		);
		add_settings_field( 'geob_areas_list', '', array( self::class, 'renderAreas' ), self::SLUG, 'geob_areas' );

		add_settings_section(
			'geob_bypass',
			__( 'Bypass and exceptions', 'geo-block' ),
			array( self::class, 'renderBypassSection' ),
			self::SLUG
		);
		add_settings_field( 'geob_bypass_group', '', array( self::class, 'renderBypass' ), self::SLUG, 'geob_bypass' );

		add_settings_section(
			'geob_advanced',
			__( 'Advanced', 'geo-block' ),
			array( self::class, 'renderAdvancedSection' ),
			self::SLUG
		);
		add_settings_field( 'geob_fail_mode', __( 'Unknown country', 'geo-block' ), array( self::class, 'renderFailMode' ), self::SLUG, 'geob_advanced' );
		add_settings_field( 'geob_db_path', __( 'GeoLite2 database', 'geo-block' ), array( self::class, 'renderDbPath' ), self::SLUG, 'geob_advanced' );
		add_settings_field( 'geob_log_enabled', __( 'Block log', 'geo-block' ), array( self::class, 'renderLogEnabled' ), self::SLUG, 'geob_advanced' );
		add_settings_field( 'geob_log_retention', __( 'Log retention', 'geo-block' ), array( self::class, 'renderRetentionDays' ), self::SLUG, 'geob_advanced' );
	}

	/**
	 * Loads the admin assets on the plugin page only.
	 *
	 * @param string $hook Current admin page hook.
	 *
	 * @return void
	 */
	public static function enqueueAssets( string $hook ): void {
		if ( 'settings_page_' . self::SLUG !== $hook ) {
			return;
		}

		wp_enqueue_style( 'geob-admin', GEOB_URL . 'assets/admin.css', array(), GEOB_VERSION );
		wp_enqueue_script( 'geob-admin', GEOB_URL . 'assets/admin.js', array(), GEOB_VERSION, true );
		wp_localize_script(
			'geob-admin',
			'geobAdmin',
			array(
				'strings' => array(
					/* translators: %d: number of selected countries. */
					'selected' => __( 'Selected: %d', 'geo-block' ),
				),
			)
		);
	}

	/**
	 * Renders the page.
	 *
	 * @return void
	 */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		?>
		<div class="wrap geob-wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
			<?php
			settings_errors();
			self::renderStatusBox();
			self::renderWarnings();
			?>
			<form action="options.php" method="post">
				<?php
				settings_fields( self::GROUP );
				do_settings_sections( self::SLUG );
				submit_button();
				?>
			</form>
			<p>
				<a href="<?php echo esc_url( admin_url( 'tools.php?page=' . LogPage::SLUG ) ); ?>">
					<?php esc_html_e( 'View block log', 'geo-block' ); ?>
				</a>
			</p>
		</div>
		<?php
	}

	/**
	 * Renders the status table at the top of the page.
	 *
	 * @return void
	 */
	private static function renderStatusBox(): void {
		$status    = DatabaseStatus::inspect();
		$mode      = 'block' === Settings::mode() ? __( 'block list', 'geo-block' ) : __( 'allow list', 'geo-block' );
		$state     = Settings::enabled() ? __( 'enabled', 'geo-block' ) : __( 'disabled', 'geo-block' );
		$age       = $status->ageDays();
		$countries = count( Settings::countries() );
		?>
		<table class="widefat striped geob-status">
			<tbody>
				<tr>
					<th scope="row"><?php esc_html_e( 'Plugin version', 'geo-block' ); ?></th>
					<td><?php echo esc_html( GEOB_VERSION ); ?></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Protection', 'geo-block' ); ?></th>
					<td>
						<?php
						echo esc_html(
							sprintf(
								/* translators: 1: enabled or disabled, 2: access mode. */
								__( '%1$s, %2$s', 'geo-block' ),
								$state,
								$mode
							)
						);
						?>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Countries in the rule', 'geo-block' ); ?></th>
					<td><?php echo esc_html( (string) $countries ); ?></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'GeoLite2 database', 'geo-block' ); ?></th>
					<td>
						<?php if ( ! $status->exists ) : ?>
							<span class="geob-bad"><?php esc_html_e( 'File not found', 'geo-block' ); ?></span>
							<code><?php echo esc_html( $status->path ); ?></code>
						<?php elseif ( ! $status->readable ) : ?>
							<span class="geob-bad"><?php esc_html_e( 'File is not readable', 'geo-block' ); ?></span>
							<code><?php echo esc_html( $status->path ); ?></code>
						<?php else : ?>
							<code><?php echo esc_html( $status->path ); ?></code><br />
							<?php
							$details = sprintf(
								/* translators: 1: file size, 2: human readable age, 3: age in days. */
								__( 'Size: %1$s, modified %2$s ago (%3$d days)', 'geo-block' ),
								size_format( $status->size ),
								human_time_diff( $status->modified_at, time() ),
								(int) $age
							);
							echo esc_html( $details );
							?>
						<?php endif; ?>
					</td>
				</tr>
			</tbody>
		</table>
		<?php
	}

	/**
	 * Renders configuration warnings that protect against locking people out.
	 *
	 * @return void
	 */
	private static function renderWarnings(): void {
		foreach ( self::warnings() as $warning ) {
			printf(
				'<div class="notice notice-%1$s"><p><strong>%2$s</strong> %3$s</p></div>',
				esc_attr( $warning[0] ),
				'error' === $warning[0] ? esc_html__( 'Error:', 'geo-block' ) : esc_html__( 'Warning:', 'geo-block' ),
				esc_html( $warning[1] )
			);
		}
	}

	/**
	 * Collects the current configuration warnings.
	 *
	 * @return array<int, array{0: string, 1: string}> Severity and message pairs.
	 */
	private static function warnings(): array {
		$warnings    = array();
		$mode        = Settings::mode();
		$countries   = Settings::countries();
		$status      = DatabaseStatus::inspect();
		$trusted_ips = Settings::trustedIps();
		$search_bots = Settings::searchBots();

		if ( 'allow' === $mode && array() === $countries ) {
			$warnings[] = array(
				'error',
				__( 'No countries are selected in allow list mode: every visitor will be blocked.', 'geo-block' ),
			);
		}

		if ( Settings::area( 'login' ) && array() === $trusted_ips ) {
			$warnings[] = array(
				'warning',
				__( 'The login screen is protected and the trusted IP list is empty. Staff connecting from abroad will not be able to sign in: add at least one trusted IP address or disable the login area.', 'geo-block' ),
			);
		}

		if ( $search_bots && 'allow' === $mode ) {
			$warnings[] = array(
				'warning',
				__( 'The search engine bot bypass relies on the User-Agent header and can be spoofed to skip the block. Turn it off if the restriction is legally binding.', 'geo-block' ),
			);
		}

		if ( 'closed' === Settings::failMode() && ! $status->readable ) {
			$warnings[] = array(
				'error',
				__( 'Unknown countries are blocked (fail mode: closed) but the GeoLite2 database is missing or unreadable: every visitor without a trusted IP will be blocked.', 'geo-block' ),
			);
		}

		return $warnings;
	}

	/**
	 * Section intro: general.
	 *
	 * @return void
	 */
	public static function renderGeneralSection(): void {
		echo '<p>' . esc_html__( 'Decide who may reach the site and which countries the rule applies to.', 'geo-block' ) . '</p>';
	}

	/**
	 * Section intro: blocked response.
	 *
	 * @return void
	 */
	public static function renderResponseSection(): void {
		echo '<p>' . esc_html__( 'What a blocked visitor receives: a redirect when a target URL is set, otherwise an HTTP error page.', 'geo-block' ) . '</p>';
	}

	/**
	 * Section intro: areas.
	 *
	 * @return void
	 */
	public static function renderAreasSection(): void {
		echo '<p>' . esc_html__( 'Each area can be protected independently. Untick an area to leave it fully open.', 'geo-block' ) . '</p>';
	}

	/**
	 * Section intro: bypass.
	 *
	 * @return void
	 */
	public static function renderBypassSection(): void {
		echo '<p>' . esc_html__( 'Exceptions are checked before the country lookup, so they always let the request through.', 'geo-block' ) . '</p>';
	}

	/**
	 * Section intro: advanced.
	 *
	 * @return void
	 */
	public static function renderAdvancedSection(): void {
		echo '<p>' . esc_html__( 'Database location, behaviour when the country is unknown and the optional block log.', 'geo-block' ) . '</p>';
	}

	/**
	 * Toggle: master switch.
	 *
	 * @return void
	 */
	public static function renderEnabled(): void {
		self::checkbox(
			'enabled',
			Settings::enabled(),
			__( 'Enable geo blocking', 'geo-block' ),
			__( 'When disabled the plugin does no lookups and lets every request through.', 'geo-block' )
		);
	}

	/**
	 * Radios: allow list or block list.
	 *
	 * @return void
	 */
	public static function renderMode(): void {
		$mode    = Settings::mode();
		$choices = array(
			'allow' => __( 'Allow list: only the selected countries may visit the site.', 'geo-block' ),
			'block' => __( 'Block list: the selected countries are blocked, everyone else may visit.', 'geo-block' ),
		);
		?>
		<fieldset>
			<legend class="screen-reader-text"><?php esc_html_e( 'Access mode', 'geo-block' ); ?></legend>
			<?php foreach ( $choices as $value => $label ) : ?>
				<p>
					<label>
						<input type="radio" name="<?php echo esc_attr( self::fieldName( 'mode' ) ); ?>" value="<?php echo esc_attr( $value ); ?>" <?php checked( $value, $mode ); ?> />
						<?php echo esc_html( $label ); ?>
					</label>
				</p>
			<?php endforeach; ?>
		</fieldset>
		<?php
	}

	/**
	 * Multi select with country search.
	 *
	 * @return void
	 */
	public static function renderCountries(): void {
		$selected   = array_flip( Settings::countries() );
		$countries  = self::sortedCountries();
		$popular    = array_values( array_intersect( self::POPULAR_COUNTRIES, array_keys( $countries ) ) );
		$remaining  = array_diff_key( $countries, array_flip( $popular ) );
		$show_empty = 'allow' === Settings::mode() && array() === $selected;
		$count_text = sprintf(
			/* translators: %d: number of selected countries. */
			__( 'Selected: %d', 'geo-block' ),
			count( $selected )
		);
		?>
		<input type="hidden" name="<?php echo esc_attr( self::fieldName( 'countries' ) ); ?>[]" value="" />
		<p>
			<label for="geob-country-filter" class="screen-reader-text"><?php esc_html_e( 'Search countries', 'geo-block' ); ?></label>
			<input type="search" id="geob-country-filter" class="geob-country-filter" placeholder="<?php echo esc_attr__( 'Search country…', 'geo-block' ); ?>" />
		</p>
		<select id="geob-countries" name="<?php echo esc_attr( self::fieldName( 'countries' ) ); ?>[]" multiple="multiple" size="12" class="geob-countries">
			<optgroup label="<?php echo esc_attr__( 'Popular', 'geo-block' ); ?>">
				<?php foreach ( $popular as $code ) : ?>
					<option value="<?php echo esc_attr( $code ); ?>" <?php selected( isset( $selected[ $code ] ) ); ?>>
						<?php echo esc_html( CountryList::name( $code ) . ' (' . $code . ')' ); ?>
					</option>
				<?php endforeach; ?>
			</optgroup>
			<optgroup label="<?php echo esc_attr__( 'All countries', 'geo-block' ); ?>">
				<?php foreach ( $remaining as $code => $name ) : ?>
					<option value="<?php echo esc_attr( $code ); ?>" <?php selected( isset( $selected[ $code ] ) ); ?>>
						<?php echo esc_html( $name . ' (' . $code . ')' ); ?>
					</option>
				<?php endforeach; ?>
			</optgroup>
		</select>
		<p id="geob-selected-count" class="geob-count"><?php echo esc_html( $count_text ); ?></p>
		<p id="geob-empty-warning" class="geob-inline-warning" <?php echo esc_attr( $show_empty ? '' : 'hidden' ); ?>>
			<?php esc_html_e( 'No countries selected: in allow list mode every visitor will be blocked.', 'geo-block' ); ?>
		</p>
		<p class="description"><?php esc_html_e( 'Use Ctrl/Cmd or Shift to select more than one country. The search box narrows the list while you type.', 'geo-block' ); ?></p>
		<?php
	}

	/**
	 * URL of the blocked visitor redirect.
	 *
	 * @return void
	 */
	public static function renderRedirectUrl(): void {
		?>
		<input
			type="url"
			class="regular-text code"
			name="<?php echo esc_attr( self::fieldName( 'redirect_url' ) ); ?>"
			value="<?php echo esc_attr( Settings::redirectUrl() ); ?>"
			placeholder="https://example.com/blocked"
		/>
		<p class="description"><?php esc_html_e( 'Leave empty to answer with the fallback status instead of redirecting. Only http and https addresses are accepted. When the target is on this site, its path is excluded from blocking automatically.', 'geo-block' ); ?></p>
		<?php
	}

	/**
	 * Fallback HTTP status when no redirect is configured.
	 *
	 * @return void
	 */
	public static function renderFallbackStatus(): void {
		$status = Settings::fallbackStatus();
		?>
		<select name="<?php echo esc_attr( self::fieldName( 'fallback_status' ) ); ?>">
			<option value="403" <?php selected( 403, $status ); ?>><?php esc_html_e( '403 Forbidden', 'geo-block' ); ?></option>
			<option value="404" <?php selected( 404, $status ); ?>><?php esc_html_e( '404 Not Found', 'geo-block' ); ?></option>
		</select>
		<p class="description"><?php esc_html_e( 'Used only when the redirect target is empty.', 'geo-block' ); ?></p>
		<?php
	}

	/**
	 * Checkbox grid of protected areas.
	 *
	 * @return void
	 */
	public static function renderAreas(): void {
		?>
		<table class="widefat striped geob-areas">
			<tbody>
				<?php foreach ( self::areas() as $key => $area ) : ?>
					<tr>
						<td class="geob-area-toggle">
							<?php self::checkbox( 'areas[' . $key . ']', Settings::area( $key ), $area[0] ); ?>
						</td>
						<td><?php echo esc_html( $area[1] ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * Bypass group: capability, trusted IPs, bots.
	 *
	 * @return void
	 */
	public static function renderBypass(): void {
		$capabilities = self::capabilities();
		?>
		<div class="geob-bypass">
			<?php
			self::checkbox(
				'bypass[logged_in]',
				Settings::bypassLoggedIn(),
				__( 'Bypass for logged-in users with the capability below', 'geo-block' ),
				__( 'Checked before the country lookup, so the selected capability keeps full access from anywhere.', 'geo-block' )
			);
			?>
			<p>
				<label for="geob-capability"><?php esc_html_e( 'Bypass capability', 'geo-block' ); ?></label><br />
				<input
					type="text"
					id="geob-capability"
					name="<?php echo esc_attr( self::fieldName( 'bypass' ) ); ?>[capability]"
					value="<?php echo esc_attr( Settings::bypassCapability() ); ?>"
					list="geob-capabilities"
					class="regular-text code"
				/>
				<datalist id="geob-capabilities">
					<?php foreach ( $capabilities as $capability ) : ?>
						<option value="<?php echo esc_attr( $capability ); ?>"></option>
					<?php endforeach; ?>
				</datalist>
				<span class="description"><?php esc_html_e( 'Only lowercase letters, digits and underscores; dots and dashes are not supported.', 'geo-block' ); ?></span>
			</p>
			<p>
				<label for="geob-trusted-ips"><?php esc_html_e( 'Trusted IP addresses and CIDR ranges', 'geo-block' ); ?></label><br />
				<textarea
					id="geob-trusted-ips"
					name="<?php echo esc_attr( self::fieldName( 'bypass' ) ); ?>[trusted_ips]"
					rows="4"
					class="large-text code"
					placeholder="203.0.113.10&#10;198.51.100.0/24&#10;2001:db8::/32"
				><?php echo esc_textarea( implode( "\n", Settings::trustedIps() ) ); ?></textarea>
				<span class="description"><?php esc_html_e( 'One address or CIDR range per line. Invalid entries are dropped when the form is saved.', 'geo-block' ); ?></span>
			</p>
			<?php
			self::checkbox(
				'bypass[search_bots]',
				Settings::searchBots(),
				__( 'Bypass for search engine bots', 'geo-block' ),
				__( 'Detected by User-Agent, which any client can spoof. It protects search visibility but is not a security control.', 'geo-block' )
			);
			?>
		</div>
		<?php
	}

	/**
	 * Behaviour when the country is unknown.
	 *
	 * @return void
	 */
	public static function renderFailMode(): void {
		$mode = Settings::failMode();
		?>
		<select name="<?php echo esc_attr( self::fieldName( 'fail_mode' ) ); ?>">
			<option value="open" <?php selected( 'open', $mode ); ?>><?php esc_html_e( 'Let the request through (fail open)', 'geo-block' ); ?></option>
			<option value="closed" <?php selected( 'closed', $mode ); ?>><?php esc_html_e( 'Block the request (fail closed)', 'geo-block' ); ?></option>
		</select>
		<p class="description"><?php esc_html_e( 'Applies when the database is missing, the address is private or the reader fails. Fail open keeps the site reachable in an outage.', 'geo-block' ); ?></p>
		<?php
	}

	/**
	 * Path of the MaxMind database file.
	 *
	 * @return void
	 */
	public static function renderDbPath(): void {
		$status = DatabaseStatus::inspect();
		?>
		<input
			type="text"
			class="large-text code"
			name="<?php echo esc_attr( self::fieldName( 'db_path' ) ); ?>"
			value="<?php echo esc_attr( Settings::dbPath() ); ?>"
		/>
		<p class="description"><?php esc_html_e( 'Absolute path to GeoLite2-Country.mmdb inside wp-content/uploads. Upload the file manually; the plugin never downloads it.', 'geo-block' ); ?></p>
		<?php if ( ! $status->exists ) : ?>
			<p class="description geob-bad"><?php esc_html_e( 'The configured file does not exist yet.', 'geo-block' ); ?></p>
		<?php endif; ?>
		<?php
	}

	/**
	 * Toggle: block log.
	 *
	 * @return void
	 */
	public static function renderLogEnabled(): void {
		self::checkbox(
			'log_enabled',
			Settings::logEnabled(),
			__( 'Log blocked requests', 'geo-block' ),
			__( 'Stores the visitor IP address, country, area, URI and User-Agent. Off by default to limit personal data processing.', 'geo-block' )
		);
	}

	/**
	 * Number input: log retention.
	 *
	 * @return void
	 */
	public static function renderRetentionDays(): void {
		?>
		<input
			type="number"
			min="1"
			max="365"
			step="1"
			class="small-text"
			name="<?php echo esc_attr( self::fieldName( 'log_retention_days' ) ); ?>"
			value="<?php echo esc_attr( (string) Settings::retentionDays() ); ?>"
		/>
		<span class="description"><?php esc_html_e( 'Days to keep log entries (1-365). Older rows are removed by a daily cron job.', 'geo-block' ); ?></span>
		<?php
	}

	/**
	 * Renders a checkbox with a hidden "0" companion.
	 *
	 * @param string $field       Option key path, for example "bypass[logged_in]".
	 * @param bool   $checked     Current state.
	 * @param string $label       Visible label.
	 * @param string $description Optional help text.
	 *
	 * @return void
	 */
	private static function checkbox( string $field, bool $checked, string $label, string $description = '' ): void {
		$name = self::fieldName( $field );
		$id   = 'geob-' . str_replace( array( '[', ']' ), array( '-', '' ), $field );
		?>
		<input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="0" />
		<label for="<?php echo esc_attr( $id ); ?>">
			<input type="checkbox" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" value="1" <?php checked( $checked ); ?> />
			<?php echo esc_html( $label ); ?>
		</label>
		<?php if ( '' !== $description ) : ?>
			<p class="description"><?php echo esc_html( $description ); ?></p>
		<?php endif; ?>
		<?php
	}

	/**
	 * Builds the full form field name.
	 *
	 * "areas[frontend]" becomes "geob_settings[areas][frontend]".
	 *
	 * @param string $field Option key path.
	 *
	 * @return string
	 */
	private static function fieldName( string $field ): string {
		$parts = explode( '[', str_replace( ']', '', $field ) );

		return self::FIELD_PREFIX . '[' . implode( '][', $parts ) . ']';
	}

	/**
	 * Country names sorted alphabetically, ignoring Polish diacritics.
	 *
	 * @return array<string, string> ISO2 code => Polish name.
	 */
	private static function sortedCountries(): array {
		$countries = CountryList::all();

		uksort(
			$countries,
			static function ( string $left, string $right ) use ( $countries ): int {
				return strcasecmp( self::fold( $countries[ $left ] ), self::fold( $countries[ $right ] ) );
			}
		);

		return $countries;
	}

	/**
	 * Replaces Polish diacritics with their base letters for sorting.
	 *
	 * @param string $text Input text.
	 *
	 * @return string
	 */
	private static function fold( string $text ): string {
		return strtr(
			$text,
			array(
				'ą' => 'a',
				'ć' => 'c',
				'ę' => 'e',
				'ł' => 'l',
				'ń' => 'n',
				'ó' => 'o',
				'ś' => 's',
				'ź' => 'z',
				'ż' => 'z',
				'Ą' => 'A',
				'Ć' => 'C',
				'Ę' => 'E',
				'Ł' => 'L',
				'Ń' => 'N',
				'Ó' => 'O',
				'Ś' => 'S',
				'Ź' => 'Z',
				'Ż' => 'Z',
			)
		);
	}

	/**
	 * Describes the protectable areas: label and help text.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	private static function areas(): array {
		return array(
			'frontend'    => array(
				__( 'Site front-end', 'geo-block' ),
				__( 'Regular pages, posts and archives.', 'geo-block' ),
			),
			'woocommerce' => array(
				__( 'WooCommerce', 'geo-block' ),
				__( 'Shop, cart, checkout and account pages.', 'geo-block' ),
			),
			'ajax'        => array(
				__( 'AJAX (admin-ajax.php)', 'geo-block' ),
				__( 'Requests served by admin-ajax.php.', 'geo-block' ),
			),
			'rest'        => array(
				__( 'REST API', 'geo-block' ),
				__( 'Requests under /wp-json/. REST answers with a 403 WP_Error instead of a redirect.', 'geo-block' ),
			),
			'login'       => array(
				__( 'Login screen', 'geo-block' ),
				__( 'wp-login.php. Blocked visitors cannot sign in, so the logged-in bypass does not help them.', 'geo-block' ),
			),
			'admin'       => array(
				__( 'WP Admin', 'geo-block' ),
				__( 'All wp-admin screens except admin-ajax.php and admin-post.php.', 'geo-block' ),
			),
			'feeds'       => array(
				__( 'Feeds', 'geo-block' ),
				__( 'RSS and Atom feeds.', 'geo-block' ),
			),
			'sitemap'     => array(
				__( 'Sitemaps', 'geo-block' ),
				__( 'Core XML sitemaps.', 'geo-block' ),
			),
			'cron'        => array(
				__( 'WP-Cron', 'geo-block' ),
				__( 'Scheduled events triggered over HTTP. WP-CLI runs are never blocked.', 'geo-block' ),
			),
		);
	}

	/**
	 * Capabilities offered in the bypass datalist.
	 *
	 * @return string[]
	 */
	private static function capabilities(): array {
		$capabilities = self::CORE_CAPABILITIES;

		if ( function_exists( 'get_editable_roles' ) ) {
			foreach ( get_editable_roles() as $role ) {
				if ( ! is_array( $role ) || empty( $role['capabilities'] ) || ! is_array( $role['capabilities'] ) ) {
					continue;
				}

				foreach ( $role['capabilities'] as $capability => $granted ) {
					if ( $granted ) {
						$capabilities[] = (string) $capability;
					}
				}
			}
		}

		$capabilities = array_unique( array_filter( $capabilities, 'is_string' ) );
		sort( $capabilities );

		return $capabilities;
	}
}
