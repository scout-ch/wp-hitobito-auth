<?php
/**
 * Plugin options handling class.
 *
 * @package   AuthFlow Sync for Hitobito
 * @category  Settings
 * @author    Pfadi Laupen
 * @copyright 2025 Pfadi Laupen
 * @license   http://www.gnu.org/licenses/gpl-2.0.txt GPL-2.0+
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * AuthFlowSync_Option_Settings class.
 *
 * Settings live in upstream's option row (AuthFlowSync_Oidc_Option_Settings::OPTION_NAME,
 * `authflowsync_settings` after the fork renames). Defaults are grouped by settings tab
 * in get_tab_defaults().
 */
class AuthFlowSync_Option_Settings extends AuthFlowSync_Oidc_Option_Settings {

	/**
	 * The full merged defaults, kept for get_defaults().
	 *
	 * @var array<string,mixed>
	 */
	protected $hitobito_defaults = array();

	/**
	 * Constructor. $extra_defaults override the per-tab defaults.
	 *
	 * @param array<string,mixed> $extra_defaults  Optional caller-level overrides.
	 * @param bool                $granular_defaults Pass through to parent.
	 */
	public function __construct( $extra_defaults = array(), $granular_defaults = true ) {
		$defaults = array_merge( self::get_tab_defaults(), $extra_defaults );

		$this->hitobito_defaults = $defaults;

		// ← Hitobito: the instance can be preselected in wp-config.php.
		$this->environment_settings['endpoint_url'] = 'AUTHFLOWSYNC_ENDPOINT_URL';

		parent::__construct( $defaults, $granular_defaults );

		// The parent fills in defaults with array_replace_recursive(), which
		// merges lists row by row: a stored empty rule list would get the
		// default rule back. A stored list replaces the default as a whole.
		$stored = get_option( self::OPTION_NAME );
		if ( is_array( $stored ) && isset( $stored['hitobito_role_mappings'] ) && is_array( $stored['hitobito_role_mappings'] ) ) {
			$this->values['hitobito_role_mappings'] = $stored['hitobito_role_mappings'];
		}

		$this->apply_instance_endpoints();
	}

	/**
	 * Hitobito instances selectable on the settings page: key => base URL.
	 *
	 * Filter `authflowsync_endpoint_url_base_map` adds or changes instances
	 * (pair it with `authflowsync_endpoint_url_field_choices` for the label).
	 *
	 * @return array<string,string>
	 */
	public static function get_instance_base_urls() {
		$map = apply_filters(
			'authflowsync_endpoint_url_base_map',
			array(
				'pbs_prod'   => 'https://db.scout.ch/',
				'pbs_test'   => 'https://pbs.puzzle.ch/',
				'jubla_prod' => 'https://db.jubla.ch/',
				'jubla_test' => 'https://jubla.puzzle.ch/',
			)
		);

		return is_array( $map ) ? $map : array();
	}

	/**
	 * Base URL of a Hitobito instance selection: a key of
	 * get_instance_base_urls(), or a custom URL.
	 *
	 * @param mixed $selection Stored `endpoint_url` value.
	 *
	 * @return string Base URL with a trailing slash, or '' if it does not resolve.
	 */
	public static function resolve_instance_base_url( $selection ) {
		if ( ! is_string( $selection ) || '' === trim( $selection ) ) {
			return '';
		}

		$map = self::get_instance_base_urls();
		$url = isset( $map[ $selection ] ) ? $map[ $selection ] : trim( $selection );
		if ( ! preg_match( '#^[a-z][a-z0-9+.-]*://#i', $url ) ) {
			// Custom values are stored as entered; https is the default scheme.
			$url = 'https://' . ltrim( $url, '/' );
		}

		// Syntax only: the requests themselves go through wp_safe_remote_*().
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) || ! preg_match( '/^[a-z0-9.-]+$/i', $parts['host'] )
			|| ! in_array( strtolower( $parts['scheme'] ?? '' ), array( 'http', 'https' ), true )
			|| isset( $parts['user'] ) || isset( $parts['query'] ) || isset( $parts['fragment'] ) ) {
			return '';
		}

		return trailingslashit( $url );
	}

	/**
	 * Hitobito's standard OpenID Connect endpoints below an instance's base URL
	 * (the paths its discovery document lists).
	 *
	 * @param string $base_url Base URL with a trailing slash.
	 *
	 * @return array<string,string>
	 */
	public static function get_instance_endpoints( $base_url ) {
		return array(
			'endpoint_login'       => $base_url . 'oauth/authorize',
			'endpoint_token'       => $base_url . 'oauth/token',
			'endpoint_userinfo'    => $base_url . 'oauth/userinfo',
			'endpoint_end_session' => $base_url . 'oidc/logout',
			'endpoint_jwks'        => $base_url . 'oauth/discovery/keys',
		);
	}

	/**
	 * Keys filled in by apply_instance_endpoints(); never saved.
	 *
	 * @var array<string>
	 */
	protected $derived_keys = array();

	/**
	 * Preselection (ported from wp-hitobito-auth): when a Hitobito instance is
	 * selected but its endpoints were never configured (fresh install, or the
	 * instance set with AUTHFLOWSYNC_ENDPOINT_URL), use Hitobito's standard
	 * endpoints of that instance, so only the client ID and secret are needed.
	 *
	 * Fills empty endpoints only: endpoints saved by "Auto-configure", entered
	 * in advanced mode or set by constants always win. The issuer is left to
	 * the discovery (or its default, the login endpoint's origin), since some
	 * instances announce a different one. Values are kept in memory only, so a
	 * later change of the instance is followed.
	 *
	 * @return void
	 */
	protected function apply_instance_endpoints() {
		$this->derived_keys = array();
		$base_url           = self::resolve_instance_base_url( $this->__get( 'endpoint_url' ) );
		if ( '' === $base_url ) {
			return;
		}

		foreach ( self::get_instance_endpoints( $base_url ) as $key => $url ) {
			if ( '' === trim( (string) $this->__get( $key ) ) ) {
				$this->__set( $key, $url );
				$this->derived_keys[] = $key;
			}
		}
	}

	/**
	 * Endpoints currently derived from the instance (not stored settings).
	 *
	 * @return array<string,string>
	 */
	public function get_derived_values() {
		$values = array();
		foreach ( $this->derived_keys as $key ) {
			$values[ $key ] = (string) $this->__get( $key );
		}

		return $values;
	}

	/**
	 * Save the settings, without the endpoints derived from the instance.
	 *
	 * @return void
	 */
	public function save() {
		$derived = array();
		foreach ( $this->derived_keys as $key ) {
			$derived[ $key ] = $this->__get( $key );
			$this->__set( $key, '' );
		}

		parent::save();

		foreach ( $derived as $key => $value ) {
			$this->__set( $key, $value );
		}
	}

	/**
	 * Return all default settings, grouped by settings tab.
	 *
	 * @return array<string,mixed>
	 */
	public static function get_tab_defaults() {
		return array(

			// ── Connection tab ────────────────────────────────────────────────
			// (advanced) marks fields hidden in simple mode. A fresh install
			// shows only Hitobito URL, credentials and scope; the rest comes
			// from Auto-configure and does not need hand-editing.
			'simple_settings'        => 1,                                                       // iOS-style toggle for simple/advanced view
			'endpoint_url'           => defined( 'AUTHFLOWSYNC_ENDPOINT_URL' )          ? AUTHFLOWSYNC_ENDPOINT_URL          : 'pbs_prod',  // Hitobito instance (key or URL); preselects the endpoints
			'login_type'             => defined( 'AUTHFLOWSYNC_LOGIN_TYPE' )            ? AUTHFLOWSYNC_LOGIN_TYPE            : 'button',
			'client_id'              => defined( 'AUTHFLOWSYNC_CLIENT_ID' )             ? AUTHFLOWSYNC_CLIENT_ID             : '',
			'client_secret'          => defined( 'AUTHFLOWSYNC_CLIENT_SECRET' )         ? AUTHFLOWSYNC_CLIENT_SECRET         : '',
			// Without `openid` Hitobito issues no authorization code and login
			// fails with "Invalid token response"; `with_roles` adds roles[].
			'scope'                  => defined( 'AUTHFLOWSYNC_CLIENT_SCOPE' )           ? AUTHFLOWSYNC_CLIENT_SCOPE          : 'openid with_roles',
			'endpoint_login'         => defined( 'AUTHFLOWSYNC_ENDPOINT_LOGIN_URL' )    ? AUTHFLOWSYNC_ENDPOINT_LOGIN_URL    : '',           // (advanced)
			'endpoint_userinfo'      => defined( 'AUTHFLOWSYNC_ENDPOINT_USERINFO_URL' ) ? AUTHFLOWSYNC_ENDPOINT_USERINFO_URL : '',           // (advanced)
			'endpoint_token'         => defined( 'AUTHFLOWSYNC_ENDPOINT_TOKEN_URL' )    ? AUTHFLOWSYNC_ENDPOINT_TOKEN_URL    : '',           // (advanced)
			'endpoint_end_session'   => defined( 'AUTHFLOWSYNC_ENDPOINT_LOGOUT_URL' )   ? AUTHFLOWSYNC_ENDPOINT_LOGOUT_URL   : '',           // (advanced)
			'endpoint_jwks'          => '',                                                      // (advanced) JWKS URI for JWT validation
			// Upstream 3.11.3 takes these positionally; without defaults they
			// arrive null and JWT validation fails silently.
			'issuer'                 => '',      // Expected `iss` claim; auto-configure fills it in  // (advanced)
			'jwks_cache_ttl'         => 3600,    // Seconds to cache the JWKS response                // (advanced)
			'allow_internal_idp'     => 0,       // Permit private-network IdPs (disables SSRF guard) // (advanced)
			'login_button_text'      => '',      // Upstream 3.11.3; empty means "Login with Hitobito"
			'login_button_icon'      => '',      // Image URL (same key as upstream's upcoming setting)
			'login_button_color_text'             => '', // Login button tab; empty = theme / login page
			'login_button_color_background'       => '',
			'login_button_color_border'           => '',
			'login_button_color_icon'             => '',
			'login_button_color_text_hover'       => '', // Empty = same as the normal colour
			'login_button_color_background_hover' => '',
			'login_button_color_border_hover'     => '',
			'login_button_color_icon_hover'       => '',
			'acr_values'             => defined( 'AUTHFLOWSYNC_ACR_VALUES' )            ? AUTHFLOWSYNC_ACR_VALUES            : '',           // (advanced)
			'no_sslverify'           => 0,                                                       // (advanced)
			'http_request_timeout'   => 5,                                                       // (advanced)
			'alternate_redirect_uri' => 0,                                                       // (advanced)
			'state_time_limit'       => 180,                                                     // (advanced)
			'token_refresh_enable'   => 1,                                                       // (advanced)
			'enable_pkce'            => defined( 'AUTHFLOWSYNC_ENABLE_PKCE' )           ? intval( AUTHFLOWSYNC_ENABLE_PKCE ) : 1, // Upstream 3.11.4 // (advanced)
			'identity_key'           => 'sub',      // Hitobito userinfo returns "sub"           // (advanced)
			'nickname_key'           => 'nickname', // Upstream fallback; never shown in UI      // (hidden always)
			'identify_with_username' => false,      // Superseded by username_format             // (hidden always)

			// ── Users tab ─────────────────────────────────────────────────────
			// Fresh installs start with one catch-all rule: anyone not matched by
			// a more specific rule above it gets an account without a role.
			'hitobito_role_mappings'   => array(
				array(
					'group'    => '*',
					'role'     => '*',
					'wp_role'  => AuthFlowSync_Auth_Flow::ROLE_NO_ROLE,
					'priority' => 1,
				),
			),
			'link_existing_users'      => defined( 'AUTHFLOWSYNC_LINK_EXISTING_USERS' )      ? intval( AUTHFLOWSYNC_LINK_EXISTING_USERS )      : 0,
			// Upstream 3.11.4. Hitobito sends no email_verified claim, and accounts are
			// linked by Hitobito ID (Users tab), so this stays off and hidden.
			'link_unverified_users'    => defined( 'AUTHFLOWSYNC_LINK_UNVERIFIED_USERS' )    ? intval( AUTHFLOWSYNC_LINK_UNVERIFIED_USERS )    : 0,
			'create_if_does_not_exist' => defined( 'AUTHFLOWSYNC_CREATE_IF_DOES_NOT_EXIST' ) ? intval( AUTHFLOWSYNC_CREATE_IF_DOES_NOT_EXIST ) : 0,
			'redirect_user_back'       => defined( 'AUTHFLOWSYNC_REDIRECT_USER_BACK' )       ? intval( AUTHFLOWSYNC_REDIRECT_USER_BACK )       : 0,
			'redirect_on_logout'       => defined( 'AUTHFLOWSYNC_REDIRECT_ON_LOGOUT' )       ? intval( AUTHFLOWSYNC_REDIRECT_ON_LOGOUT )       : 1,
			// User field format strings — {placeholder} values from Hitobito userinfo claim.
			// Pipe-separated alternatives: first non-empty result wins.
			'username_format'           => 'Midata-{id}',
			'firstname_format'          => '{first_name}',
			'lastname_format'           => '{last_name}',
			'nickname_format'           => '{nickname}',
			'displayname_format'        => '{first_name} {last_name}',
			'email_format'              => '{email}',
			// Whether each field is updated on every login (1 = yes, 0 = creation only).
			// Username has no toggle — it is never updated regardless.
			'firstname_format_update'   => 1,
			'lastname_format_update'    => 1,
			'nickname_format_update'    => 1,
			'displayname_format_update' => 1,
			'email_format_update'       => 1,

			// ── Authorization tab ─────────────────────────────────────────────
			'enforce_privacy' => defined( 'AUTHFLOWSYNC_ENFORCE_PRIVACY' ) ? intval( AUTHFLOWSYNC_ENFORCE_PRIVACY ) : 0,

			// ── Logging tab ───────────────────────────────────────────────────
			// log_level: 0 off, 1 basic (hitobito events), 2 verbose. enable_logging
			// exists for upstream compatibility and is synced from it on save.
			'log_level'      => 1,
			'enable_logging' => defined( 'AUTHFLOWSYNC_ENABLE_LOGGING' ) ? intval( AUTHFLOWSYNC_ENABLE_LOGGING ) : 1,
			'log_limit'      => defined( 'AUTHFLOWSYNC_LOG_LIMIT' )      ? intval( AUTHFLOWSYNC_LOG_LIMIT )      : 1000,

		);
	}

	/**
	 * Full merged defaults. Used by sanitize_settings() to recover settings
	 * wiped by an earlier save in simple mode.
	 *
	 * @return array<string,mixed>
	 */
	public function get_defaults() {
		return $this->hitobito_defaults;
	}
}
