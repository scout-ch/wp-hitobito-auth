<?php
/**
 * Hitobito Plugin subclass.
 *
 * @package   AuthFlow Sync for Hitobito
 * @category  General
 * @author    Pfadi Laupen
 * @copyright 2025 Pfadi Laupen
 * @license   http://www.gnu.org/licenses/gpl-2.0.txt GPL-2.0+
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * AuthFlowSync_Plugin class.
 *
 * Extends AuthFlowSync_Oidc to wire in the Hitobito settings, client
 * wrapper, role mapper and settings page in place of the upstream defaults.
 *
 * Upgrading: see UPGRADING.md. This file only needs changing if upstream
 * changes bootstrap() or init() itself.
 */
class AuthFlowSync_Plugin extends AuthFlowSync_Oidc {

	/**
	 * Autoloader for AuthFlowSync_ prefixed classes.
	 *
	 * Registered by bootstrap() alongside the upstream autoloader.
	 * Looks in the same includes/ directory as the upstream autoloader.
	 *
	 * @param string $class Class name to resolve.
	 *
	 * @return void
	 */
	public static function authflowsync_autoload( $class ) {
		$prefix          = 'AuthFlowSync_';
		$upstream_prefix = 'AuthFlowSync_Oidc_';

		if ( strncmp( $class, $prefix, strlen( $prefix ) ) !== 0 ) {
			return;
		}

		// The bundled upstream classes were renamed (tools/upstream/fork-renames.tsv)
		// but keep upstream's filenames, so merges still line up file for file.
		// The fork's own classes live in includes/hitobito-*.php.
		if ( strncmp( $class, $upstream_prefix, strlen( $upstream_prefix ) ) === 0 ) {
			$filename = 'openid-connect-generic-' . strtolower( str_replace( '_', '-', substr( $class, strlen( $upstream_prefix ) ) ) ) . '.php';
		} else {
			$filename = 'hitobito-' . strtolower( str_replace( '_', '-', substr( $class, strlen( $prefix ) ) ) ) . '.php';
		}
		$filepath = __DIR__ . '/' . $filename;

		if ( file_exists( $filepath ) ) {
			require_once $filepath;
		}
	}

	/**
	 * Use the Hitobito settings and the levelled logger.
	 *
	 * ← Hitobito. Upstream's bootstrap() builds its own settings and logger and
	 * passes them here (`new static( $settings, $logger )`). They are replaced
	 * unless they already are this plugin's, so tests can pass their own.
	 * Overriding the constructor instead of bootstrap() keeps upstream's
	 * bootstrap running: it aliases php-jwt, starts the service container the
	 * login button, logs and settings page need, and adds the privacy hooks.
	 *
	 * @param AuthFlowSync_Oidc_Option_Settings $settings Upstream's settings object.
	 * @param AuthFlowSync_Oidc_Option_Logger   $logger   Upstream's logger.
	 */
	public function __construct( AuthFlowSync_Oidc_Option_Settings $settings, AuthFlowSync_Oidc_Option_Logger $logger ) {
		if ( ! $settings instanceof AuthFlowSync_Option_Settings ) {
			// Defaults live in hitobito-option-settings.php.
			$settings = new AuthFlowSync_Option_Settings();
		}

		if ( ! $logger instanceof AuthFlowSync_Option_Logger ) {
			$log_level = isset( $settings->log_level ) ? intval( $settings->log_level ) : AuthFlowSync_Option_Logger::LEVEL_OFF;
			$logger    = new AuthFlowSync_Option_Logger( $log_level, $settings->log_limit );
		}

		parent::__construct( $settings, $logger );
	}

	/**
	 * Bootstrap the plugin: upstream's bootstrap(), then the Hitobito hooks.
	 *
	 * ← Hitobito. Wraps upstream's bootstrap() rather than copying it, so its
	 * later changes reach this plugin unchanged.
	 *
	 * @return void
	 */
	#[\Override]
	public static function bootstrap() {
		parent::bootstrap();

		if ( null === self::$_instance ) {
			// Dependencies missing: upstream's notice names upstream's plugin.
			remove_action( 'admin_notices', array( 'AuthFlowSync_Oidc', 'admin_notice_missing_dependencies' ) );
			remove_action( 'network_admin_notices', array( 'AuthFlowSync_Oidc', 'admin_notice_missing_dependencies' ) );
			add_action( 'admin_notices', array( __CLASS__, 'admin_notice_missing_dependencies' ) );
			return;
		}

		AuthFlowSync_OpenID_Discovery::register();
		add_action( 'admin_enqueue_scripts', array( self::$_instance, 'enqueue_admin_scripts' ) );
	}

	/**
	 * WordPress Hook 'init'.
	 *
	 * Mirrors upstream init(); Hitobito substitutions are marked inline.
	 *
	 * @return void
	 */
	#[\Override]
	public function init() {
		// ← upstream
		$this->settings = apply_filters( 'authflowsync-settings', $this->settings );

		// ← upstream: a login button preview changes settings for this request only.
		$preview = AuthFlowSync_Oidc_Login_Preview::maybe_start( $this->settings );

		// ← upstream (identical)
		$this->client = new AuthFlowSync_Oidc_Client(
			$this->settings->client_id,
			$this->settings->client_secret,
			$this->settings->scope,
			$this->settings->endpoint_login,
			$this->settings->endpoint_userinfo,
			$this->settings->endpoint_token,
			$this->get_redirect_uri( $this->settings ),
			$this->settings->acr_values,
			$this->settings->endpoint_jwks,
			$this->settings->issuer ?? '',
			$this->settings->jwks_cache_ttl,
			$this->get_state_time_limit( $this->settings ),
			$this->settings->allow_internal_idp,
			$this->logger
		);

		// ← Hitobito: use our wrapper (inherits the full upstream callback).
		$this->client_wrapper = AuthFlowSync_Client_Wrapper::register( $this->client, $this->settings, $this->logger );

		// ← upstream (identical)
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			return;
		}

		// ← Hitobito: use our subclass so make_error_output() shows a generic,
		// nicely-styled "Login failed" message instead of leaking internal
		// error reasons on the public login screen.
		AuthFlowSync_Login_Form::register( $this->settings, $this->client_wrapper, $this->client );

		// ← upstream: AuthFlowSync_Client_Wrapper::sanitize_shortcode_atts() drops the
		// attributes that would point the login elsewhere.
		add_shortcode( 'authflowsync_auth_url', array( $this, 'make_auth_url' ) );

		add_action( 'authflowsync-cron-daily', array( $this, 'cron_states_garbage_collection' ) );

		// ← upstream: never run upgrades, which can save settings, during a preview.
		if ( ! $preview ) {
			$this->upgrade();
		}

		if ( is_admin() ) {
			// ← Hitobito: use our tabbed settings page.
			AuthFlowSync_Settings_Page::register( $this->settings, $this->logger );
			// ← upstream; the notice itself is replaced below.
			add_action( 'admin_notices', array( $this, 'admin_notice_jwks_required' ) );
			// ← upstream: saving the settings lets the next login fetch the signing keys at once.
			add_filter( 'pre_update_option_' . $this->settings->get_option_name(), array( $this, 'reset_jwks_retry_wait' ) );
			// ← Hitobito: upstream's admin_notice_link_unverified_users() and
			// admin_notice_redirect_uri_changed(), and their dismiss handlers, are
			// not hooked. Both notices are only flagged by upstream's upgrade steps,
			// which upgrade() above does not run.
		}
	}

	/**
	 * Run version-dependent upgrade steps.
	 *
	 * ← Hitobito: replaces upstream's upgrade(), whose steps compare the stored
	 * version against upstream release numbers (e.g. '3.11.4'). This plugin
	 * stores its own 0.x version there, so those steps would run on every
	 * update, forever: upstream's 3.11.4 step turns PKCE off and links users
	 * without a verified email. Neither applies here: PKCE stays on (its default)
	 * and user linking by email is hidden (accounts are linked by Hitobito ID).
	 * The `ep_*` migration is for pre-3.x upstream settings, which never existed
	 * under this plugin's option name. The 3.12.0 step only flags a notice about
	 * the alternate redirect URI in subdirectory installs; the settings page
	 * shows the current URI.
	 *
	 * When upstream adds an upgrade step, decide here whether it applies, and
	 * compare against this plugin's version.
	 *
	 * @return void
	 */
	#[\Override]
	public function upgrade() {
		$last_version = get_option( 'authflowsync-plugin-version', 0 );

		if ( version_compare( self::VERSION, $last_version, '>' ) ) {
			self::setup_cron_jobs();

			// The role mapping bypass list was replaced by AuthFlowSync_Role_Guard,
			// which keeps privileged roles automatically. Drop its user meta.
			delete_metadata( 'user', 0, 'authflowsync_bypass_role_mapping', '', true );

			update_option( 'authflowsync-plugin-version', self::VERSION );
		}
	}

	/**
	 * Whether the current admin screen is one this plugin may show notices on:
	 * the Plugins list and its own settings page.
	 *
	 * ← Hitobito. Notices elsewhere would "hijack the admin dashboard"
	 * (WordPress.org guideline 11); upstream shows its JWKS notice everywhere.
	 *
	 * @return bool
	 */
	protected static function is_own_admin_screen() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		return $screen && in_array( $screen->id, array( 'plugins', 'settings_page_authflowsync-settings' ), true );
	}

	/**
	 * Admin notice when no JWKS endpoint is configured.
	 *
	 * ← Hitobito: replaces upstream's notice, which showed on every admin
	 * page, named the upstream plugin and listed other identity providers.
	 * Same conditions, limited to is_own_admin_screen().
	 *
	 * @return void
	 */
	#[\Override]
	public function admin_notice_jwks_required() {
		if ( ! current_user_can( 'manage_options' ) || ! self::is_own_admin_screen() ) {
			return;
		}

		// Only when the plugin is in use (a login endpoint is set) but the
		// JWKS endpoint that ID token signatures are verified against is not.
		if ( ! empty( $this->settings->endpoint_jwks ) || empty( $this->settings->endpoint_login ) ) {
			return;
		}

		$settings_url = admin_url( 'options-general.php?page=authflowsync-settings' );
		?>
		<div class="notice notice-error">
			<p>
				<strong><?php esc_html_e( 'AuthFlow Sync for Hitobito: JWKS endpoint missing', 'authflowsync-hitobito' ); ?></strong>
			</p>
			<p>
				<?php
				echo wp_kses_post(
					sprintf(
						/* translators: %s: URL of the plugin settings page */
						__( 'Without the JWKS endpoint, Hitobito login tokens cannot be verified securely. Open the <a href="%s">plugin settings</a> and use "Auto-configure" on the Connection tab to fill in all endpoints from your Hitobito instance.', 'authflowsync-hitobito' ),
						esc_url( $settings_url )
					)
				);
				?>
			</p>
		</div>
		<?php
	}

	/**
	 * Admin notice shown when the Composer dependencies are missing.
	 *
	 * ← Hitobito. Reached only when vendor/autoload.php is absent, which means
	 * the plugin was installed from a source tree rather than a release build.
	 *
	 * @return void
	 */
	#[\Override]
	public static function admin_notice_missing_dependencies() {
		if ( ! current_user_can( 'activate_plugins' ) || ! self::is_own_admin_screen() ) {
			return;
		}
		?>
		<div class="notice notice-error">
			<p>
				<strong><?php esc_html_e( 'AuthFlow Sync for Hitobito is inactive: dependencies are missing.', 'authflowsync-hitobito' ); ?></strong>
			</p>
			<p>
				<?php esc_html_e( 'The plugin needs its bundled libraries to verify Hitobito login tokens, and vendor/autoload.php was not found. Login via Hitobito is unavailable until this is resolved; the rest of the site is unaffected.', 'authflowsync-hitobito' ); ?>
			</p>
			<p>
				<?php esc_html_e( 'Install the official release archive, or from a source checkout run:', 'authflowsync-hitobito' ); ?>
				<code>composer install --no-dev --optimize-autoloader</code>
			</p>
		</div>
		<?php
	}

	/**
	 * Enqueue admin scripts and styles.
	 *
	 * ← Hitobito: Enqueue auto-configuration JS on settings pages.
	 *
	 * @param string $hook The current page hook.
	 *
	 * @return void
	 */
	public function enqueue_admin_scripts( $hook ) {
		// Only enqueue on this plugin's settings page (settings_page_authflowsync-settings).
		if ( false === strpos( $hook, 'authflowsync' ) ) {
			return;
		}

		$auto_config_js = __DIR__ . '/js/hitobito-auto-config.js';

		if ( file_exists( $auto_config_js ) ) {
			wp_enqueue_script(
				'authflowsync-auto-config',
				plugins_url( 'includes/js/hitobito-auto-config.js', __DIR__ ),
				array(),
				filemtime( $auto_config_js ),
				true
			);

			// Pass nonce for AJAX security.
			wp_localize_script(
				'authflowsync-auto-config',
				'authflowsyncConfig',
				array(
					'nonce' => wp_create_nonce( 'authflowsync-discovery' ),
					'ajax_url' => admin_url( 'admin-ajax.php' ),
				)
			);
		}
	}
}





// Upstream's bootstrap() instantiates this class and so needs the Hitobito
// classes; Composer's classmap covers only upstream's files.
spl_autoload_register( array( 'AuthFlowSync_Plugin', 'authflowsync_autoload' ) );
