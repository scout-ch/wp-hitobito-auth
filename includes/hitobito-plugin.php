<?php
/**
 * Hitobito Plugin subclass.
 *
 * @package   MiData Auth
 * @category  General
 * @author    Pfadi Laupen
 * @copyright 2025 Pfadi Laupen
 * @license   http://www.gnu.org/licenses/gpl-2.0.txt GPL-2.0+
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Hitobito_Plugin class.
 *
 * Extends OpenID_Connect_Generic to wire in the Hitobito settings, client
 * wrapper, role mapper and settings page in place of the upstream defaults.
 *
 * Upgrading: see UPGRADING.md. This file only needs changing if upstream
 * changes bootstrap() or init() itself.
 */
class Hitobito_Plugin extends OpenID_Connect_Generic {

	/**
	 * Autoloader for Hitobito_ prefixed classes.
	 *
	 * Registered by bootstrap() alongside the upstream autoloader.
	 * Looks in the same includes/ directory as the upstream autoloader.
	 *
	 * @param string $class Class name to resolve.
	 *
	 * @return void
	 */
	public static function hitobito_autoload( $class ) {
		if ( strncmp( $class, 'Hitobito_', 9 ) !== 0 ) {
			return;
		}

		$filename = strtolower( str_replace( '_', '-', $class ) ) . '.php';
		$filepath = __DIR__ . '/' . $filename;

		if ( file_exists( $filepath ) ) {
			require_once $filepath;
		}
	}

	/**
	 * Bootstrap the Hitobito plugin.
	 *
	 * Mirrors upstream bootstrap() exactly — Hitobito additions are clearly
	 * marked so diffs against future upstream versions are trivial.
	 *
	 * Hitobito changes vs upstream:
	 *   + spl_autoload_register for hitobito_autoload          ← Hitobito
	 *   + Hitobito_Role_Mapper::register()                     ← Hitobito
	 *   ~ new Hitobito_Option_Settings() instead of upstream   ← Hitobito
	 *
	 * To change defaults edit the hitobito-option-settings-<tab>.php files.
	 *
	 * @return void
	 */
	public static function bootstrap() {
		// Upstream autoloader (handles OpenID_Connect_Generic_ prefix).
		spl_autoload_register( array( 'OpenID_Connect_Generic', 'autoload' ) );

		// ← Hitobito
		spl_autoload_register( array( 'Hitobito_Plugin', 'hitobito_autoload' ) );

		// ← Hitobito: register debug/role-mapping AJAX endpoint.
		Hitobito_Role_Mapper::register();

		// ← Hitobito: defaults live in hitobito-option-settings.php.
		$settings = new Hitobito_Option_Settings();

		// ← Hitobito: levelled logger.
		$log_level = isset( $settings->log_level ) ? intval( $settings->log_level ) : Hitobito_Option_Logger::LEVEL_OFF;
		$logger = new Hitobito_Option_Logger( $log_level, $settings->log_limit );

		$plugin = new self( $settings, $logger );

		add_action( 'init', array( $plugin, 'init' ) );

		add_action( 'template_redirect', array( $plugin, 'enforce_privacy_redirect' ), 0 );
		add_filter( 'the_content_feed', array( $plugin, 'enforce_privacy_feeds' ), 999 );
		add_filter( 'the_excerpt_rss', array( $plugin, 'enforce_privacy_feeds' ), 999 );
		add_filter( 'comment_text_rss', array( $plugin, 'enforce_privacy_feeds' ), 999 );
	}

	/**
	 * WordPress Hook 'init'.
	 *
	 * Mirrors upstream init(); Hitobito substitutions are marked inline.
	 *
	 * @return void
	 */
	public function init() {
		// ← upstream (identical)
		$this->client = new OpenID_Connect_Generic_Client(
			$this->settings->client_id,
			$this->settings->client_secret,
			$this->settings->scope,
			$this->settings->endpoint_login,
			$this->settings->endpoint_userinfo,
			$this->settings->endpoint_token,
			$this->get_redirect_uri( $this->settings ),
			$this->settings->acr_values,
			$this->get_state_time_limit( $this->settings ),
			$this->logger
		);

		// ← Hitobito: use our wrapper (inherits the full upstream callback).
		$this->client_wrapper = Hitobito_Client_Wrapper::register( $this->client, $this->settings, $this->logger );

		// ← upstream (identical)
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			return;
		}

		OpenID_Connect_Generic_Login_Form::register( $this->settings, $this->client_wrapper );

		add_shortcode( 'openid_connect_generic_auth_url', array( $this->client_wrapper, 'get_authentication_url' ) );

		add_action( 'openid-connect-generic-cron-daily', array( $this, 'cron_states_garbage_collection' ) );

		$this->upgrade();

		if ( is_admin() ) {
			// ← Hitobito: use our tabbed settings page.
			Hitobito_Settings_Page::register( $this->settings, $this->logger );
		}
	}
}




