<?php
/**
 * Hitobito specific client wrapper.
 *
 * @package   AuthFlow Sync for Hitobito
 * @category  Authentication
 * @author    Pfadi Laupen
 * @copyright 2025 Pfadi Laupen
 * @license   http://www.gnu.org/licenses/gpl-2.0.txt GPL-2.0+
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * AuthFlowSync_Client_Wrapper class.
 *
 * authentication_request_callback() is inherited, not copied: when it calls
 * $this->login_user(), PHP dispatches to the override below. New users are
 * handled by filters inside upstream's create_new_user(), existing users by
 * that override.
 */
class AuthFlowSync_Client_Wrapper extends AuthFlowSync_Oidc_Client_Wrapper {

	/**
	 * Hitobito auth-flow helper.
	 *
	 * @var AuthFlowSync_Auth_Flow
	 */
	protected $auth_flow;

	/**
	 * ID of a user created in this request. Set by on_user_create(), read by
	 * login_user() to skip the existing-user flow.
	 *
	 * @var int|null
	 */
	private $newly_created_user_id = null;

	/**
	 * Constructor.
	 *
	 * @param AuthFlowSync_Oidc_Client          $client   Client instance.
	 * @param AuthFlowSync_Oidc_Option_Settings $settings Settings instance.
	 * @param AuthFlowSync_Oidc_Option_Logger   $logger   Logger instance.
	 */
	public function __construct(
		AuthFlowSync_Oidc_Client $client,
		AuthFlowSync_Oidc_Option_Settings $settings,
		AuthFlowSync_Oidc_Option_Logger $logger
	) {
		parent::__construct( $client, $settings, $logger );
		$this->auth_flow = new AuthFlowSync_Auth_Flow( $settings, $logger );
	}

	/**
	 * Register the wrapper with WordPress.
	 *
	 * The parent uses `new self()`, which would instantiate the upstream class,
	 * so the same hooks are re-registered here with `new static()`. Kept
	 * identical to upstream's register() except the Hitobito section at the end.
	 *
	 * @param AuthFlowSync_Oidc_Client          $client   Client instance.
	 * @param AuthFlowSync_Oidc_Option_Settings $settings Settings instance.
	 * @param AuthFlowSync_Oidc_Option_Logger   $logger   Logger instance.
	 *
	 * @return AuthFlowSync_Client_Wrapper
	 */
	public static function register(
		AuthFlowSync_Oidc_Client $client,
		AuthFlowSync_Oidc_Option_Settings $settings,
		AuthFlowSync_Oidc_Option_Logger $logger
	) {
		$client_wrapper = new static( $client, $settings, $logger );

		// ── Upstream hooks (mirror of parent::register(), kept in sync on upgrade) ──

		if ( $settings->endpoint_end_session ) {
			add_filter( 'allowed_redirect_hosts', array( $client_wrapper, 'update_allowed_redirect_hosts' ), 99, 1 );
			add_filter( 'logout_redirect', array( $client_wrapper, 'get_end_session_logout_redirect_url' ), 99, 3 );
		}

		add_filter( 'authflowsync-alter-request', array( $client_wrapper, 'alter_request' ), 10, 2 );

		if ( is_admin() ) {
			add_action( 'wp_ajax_authflowsync-authorize', array( $client_wrapper, 'authentication_request_callback' ) );
			add_action( 'wp_ajax_nopriv_authflowsync-authorize', array( $client_wrapper, 'authentication_request_callback' ) );
		}

		// Upstream 3.11.4: sets the browser cookie the login state is bound to,
		// and starts logins whose button was rendered after headers were sent.
		add_action( 'login_init', array( $client_wrapper, 'handle_login_init' ), 1 );

		if ( $settings->alternate_redirect_uri ) {
			add_rewrite_rule( '^authflowsync-authorize/?', 'index.php?authflowsync-authorize=1', 'top' );
			add_rewrite_tag( '%authflowsync-authorize%', '1' );
			add_action( 'parse_request', array( $client_wrapper, 'alternate_redirect_uri_parse_request' ) );
		}

		// Realigned with upstream in 3.11.3; the old form ignored this setting.
		if ( $settings->token_refresh_enable ) {
			add_action( 'init', array( $client_wrapper, 'ensure_tokens_still_fresh' ) );
		}

		// ── Hitobito-specific hooks: NEW-user creation ────────────────────────────
		// Existing-user logic lives in login_user() below.
		add_filter(
			'authflowsync-user-creation-test',
			array( $client_wrapper->auth_flow, 'filter_user_creation_test' ),
			10, 2
		);

		add_filter(
			'authflowsync-alter-user-data',
			array( $client_wrapper->auth_flow, 'filter_alter_user_data' ),
			10, 2
		);

		add_action(
			'authflowsync-user-create',
			array( $client_wrapper, 'on_user_create' ),
			10, 2
		);

		// Pre-computes formats into the claim before upstream reads nickname_key,
		// so composite formats like "{first_name} v/o {nickname}" do not error.
		add_filter(
			'authflowsync-alter-user-claim',
			array( $client_wrapper, 'filter_alter_user_claim' ),
			10, 1
		);

		// Refreshes profile fields on every login, so local WP edits do not stick.
		add_action(
			'authflowsync-update-user-using-current-claim',
			array( $client_wrapper->auth_flow, 'action_update_user_fields' ),
			10, 2
		);

		// Test Connection: a real OAuth round-trip that stops once a token is
		// obtained - never creates or logs in a user.
		if ( is_admin() ) {
			AuthFlowSync_Connection_Test::register( $client_wrapper, $settings );
		}

		return $client_wrapper;
	}

	// ── Seam: existing-user login ─────────────────────────────────────────────

	/**
	 * Override login_user() to run Hitobito role-mapping for existing users.
	 *
	 * New users are already handled by the creation-test and alter-user-data
	 * filters earlier in the pipeline, so they are skipped here. Existing users
	 * get their mapping evaluated and role updated before upstream takes over.
	 *
	 * @param WP_User $user             The user to log in.
	 * @param array   $token_response   Token response from the IDP.
	 * @param array   $id_token_claim   ID-token claim.
	 * @param array   $user_claim       Full user claim from the IDP.
	 * @param string  $subject_identity Subject identity string.
	 *
	 * @return void
	 */
	public function login_user( $user, $token_response, $id_token_claim, $user_claim, $subject_identity ): void {
		$is_new_user                 = ( null !== $this->newly_created_user_id && $user->ID === $this->newly_created_user_id );
		$this->newly_created_user_id = null;

		if ( ! $is_new_user ) {
			$roles_before = array_values( $user->roles );

			$result = $this->auth_flow->handle_existing_user_login( $user, $user_claim, $token_response );

			if ( ! $result->is_allowed() ) {
				// Persist a role strip even though login is denied, so the account
				// reflects current Hitobito state.
				if ( $result->should_update_role && empty( $result->target_roles ) ) {
					$this->apply_flow_decisions( $user, $result );
				}

				$roles_after_deny = array_values( $user->roles );
				$this->logger->log(
					array(
						'username'      => $user->user_login,
						'error_code'    => $result->error_code,
						'reason'        => $result->error_message,
						'roles_before'  => $roles_before,
						'roles_after'   => $roles_after_deny,
						'roles_changed' => ( $roles_before !== $roles_after_deny ),
					),
					'hitobito-login-denied'
				);
				$this->error_redirect( $this->flow_result_to_error( $result ) );
				return;
			}

			$this->apply_flow_decisions( $user, $result );

			$roles_after = array_values( $user->roles );
			$this->logger->log(
				array(
					'username'               => $user->user_login,
					'hitobito_id'            => get_user_meta( $user->ID, AuthFlowSync_Auth_Flow::META_HITOBITO_ID, true ),
					'roles_before'           => $roles_before,
					'roles_after'            => $roles_after,
					'roles_changed'          => ( $roles_before !== $roles_after ),
					'privileged_user'        => ! empty( $result->context['privileged_user'] ),
				),
				'hitobito-login'
			);
		}

		parent::login_user( $user, $token_response, $id_token_claim, $user_claim, $subject_identity );
	}

	/**
	 * Filter callback: authflowsync-alter-user-claim.
	 *
	 * Pre-populates the nickname before upstream's create_new_user() reads it,
	 * which would otherwise fail composite formats with "no-nickname".
	 * username_format is not injected - filter_alter_user_data() overwrites it.
	 *
	 * @param array $user_claim Hitobito user payload.
	 *
	 * @return array
	 */
	public function filter_alter_user_claim( $user_claim ) {
		$user_claim = $this->auth_flow->normalize_claim( $user_claim );

		$s = $this->settings;

		// A previous "simple mode" save can wipe this.
		if ( empty( $s->nickname_key ) ) {
			$s->nickname_key = 'nickname';
		}

		// Fallback chain: nickname_format -> displayname_format ->
		// username_format -> sub, so nobody ends up nicknamed after a raw sub.
		$user_claim = $this->auth_flow->ensure_nickname_in_claim( $user_claim );

		return $user_claim;
	}

	/**
	 * Fired by authflowsync-user-create after a new user is inserted.
	 *
	 * Stores the subject ID as meta and marks the user so login_user() skips the
	 * existing-user flow.
	 *
	 * @param WP_User $user       Newly created user.
	 * @param array   $user_claim Hitobito user payload.
	 *
	 * @return void
	 */
	public function on_user_create( WP_User $user, array $user_claim ) {
		$this->newly_created_user_id = $user->ID;

		$hitobito_id = $this->auth_flow->get_hitobito_id( $user_claim );
		if ( $hitobito_id ) {
			update_user_meta( $user->ID, AuthFlowSync_Auth_Flow::META_HITOBITO_ID, $hitobito_id );
		}

		// wp_insert_user() only accepts a single role — add any additional
		// roles from the mapping now that the user row exists.
		$user_claim   = $this->auth_flow->normalize_claim( $user_claim );
		$mappings     = $this->auth_flow->resolve_role_mappings_public( $user_claim );
		$target_roles = $this->auth_flow->target_roles_from_mappings_public( $mappings );

		if ( ! is_wp_error( $target_roles ) && count( $target_roles ) > 1 ) {
			$extra_roles = array_slice( $target_roles, 1 );
			foreach ( $extra_roles as $role ) {
				$user->add_role( $role );
			}
		}

		$this->logger->log(
			array(
				'username'    => $user->user_login,
				'hitobito_id' => $hitobito_id,
				'roles'       => array_values( $user->roles ),
			),
			'hitobito-new-user'
		);
	}

	// ── Helpers ───────────────────────────────────────────────────────────────

	/**
	 * Logs the real error but redirects with a fixed generic code, where upstream
	 * would leak the detail into ?login-error=&message=.
	 *
	 * Exception: a Test Connection run reports the real error unredacted - for an
	 * admin diagnostic, seeing the reason is the point.
	 *
	 * @param WP_Error $error The real error from the flow.
	 *
	 * @return void
	 */
	public function error_redirect( $error ) {
		// $this->logger is protected upstream - a fork invariant, see UPGRADING.md.
		$this->logger->log( $error );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only state lookup, not a form submission.
		$state = isset( $_GET['state'] ) ? sanitize_text_field( wp_unslash( $_GET['state'] ) ) : '';

		if ( AuthFlowSync_Connection_Test::is_test_state( $state ) ) {
			AuthFlowSync_Connection_Test::report_failure( $error );
			return; // report_failure() always exits; this satisfies static analysis.
		}

		// Safe without an allowed_redirect_hosts filter: wp_login_url() is always
		// this same site.
		wp_safe_redirect(
			wp_login_url() .
			'?login-error=access-denied' .
			'&message=' . urlencode( __( 'Access denied.', 'authflowsync-hitobito' ) )
		);
		exit;
	}

	/**
	 * Apply the decisions taken by the auth flow to the resolved user.
	 *
	 * @param WP_User                   $user   Target user object.
	 * @param AuthFlowSync_Auth_Flow_Result $result Flow decision result.
	 *
	 * @return void
	 */
	protected function apply_flow_decisions( WP_User $user, AuthFlowSync_Auth_Flow_Result $result ) {
		if ( $result->hitobito_id ) {
			update_user_meta( $user->ID, AuthFlowSync_Auth_Flow::META_HITOBITO_ID, $result->hitobito_id );
		}

		if ( ! $result->should_update_role ) {
			return;
		}

		// Multisite super admins are left alone entirely (also checked in the
		// auth flow). On a single site is_super_admin() is true for every
		// administrator, whose other roles the mapping does update.
		if ( is_multisite() && is_super_admin( $user->ID ) ) {
			return;
		}

		// Privileged roles the user has are kept (first, so one stays the
		// primary role); privileged target roles are dropped.
		$roles = AuthFlowSync_Role_Guard::merge_roles( $user->roles, array_filter( $result->target_roles ) );

		if ( array_values( $user->roles ) === $roles ) {
			return;
		}

		if ( empty( $roles ) ) {
			// No mappings matched — explicitly strip all roles from this user.
			$user->set_role( '' );
			return;
		}

		$primary_role = array_shift( $roles );
		$user->set_role( $primary_role );

		foreach ( $roles as $role ) {
			$user->add_role( $role );
		}
	}

	/**
	 * Convert a flow-denial result into a WP_Error.
	 *
	 * @param AuthFlowSync_Auth_Flow_Result $result Flow result.
	 *
	 * @return WP_Error
	 */
	protected function flow_result_to_error( AuthFlowSync_Auth_Flow_Result $result ) {
		$code = $result->error_code    ? $result->error_code    : 'hitobito-flow-denied';
		$msg  = $result->error_message ? $result->error_message : __( 'Login denied by Hitobito role mapping.', 'authflowsync-hitobito' );
		return new WP_Error( $code, $msg );
	}
}

