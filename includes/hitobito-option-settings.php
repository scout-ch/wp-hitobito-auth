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
 * Stores settings in its own option row ('authflowsync_hitobito_settings'). Defaults are
 * grouped by settings tab in get_tab_defaults().
 */
class AuthFlowSync_Option_Settings extends AuthFlowSync_Oidc_Option_Settings {

	/**
	 * Override the option name so Hitobito stores data separately from upstream.
	 */
	const OPTION_NAME = 'authflowsync_hitobito_settings';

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

		add_filter( 'pre_update_option_' . static::OPTION_NAME, array( $this, 'preserve_hidden_fields' ), 10, 2 );

		parent::__construct( $defaults, $granular_defaults );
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
			'endpoint_url'           => 'pbs_prod',                                              // Hitobito URL dropdown (simple mode)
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

	/**
	 * Keep advanced settings hidden by simple mode from being wiped on save.
	 *
	 * @param array<mixed> $new_value Incoming values being saved.
	 * @param array<mixed> $old_value Previously stored option values.
	 *
	 * @return array<mixed>
	 */
	public function preserve_hidden_fields( $new_value, $old_value ) {
		if ( ! is_array( $new_value ) ) {
			$new_value = array();
		}
		if ( ! is_array( $old_value ) ) {
			return $new_value;
		}

		foreach ( $old_value as $key => $value ) {
			if ( ! array_key_exists( $key, $new_value ) ) {
				$new_value[ $key ] = $value;
			}
		}

		return $new_value;
	}
}
