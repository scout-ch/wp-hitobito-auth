<?php
/**
 * Hitobito specific client wrapper.
 *
 * @package   MiData Auth
 * @category  Authentication
 * @author    Pfadi Laupen
 * @copyright 2025 Pfadi Laupen
 * @license   http://www.gnu.org/licenses/gpl-2.0.txt GPL-2.0+
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Hitobito_Client_Wrapper class.
 *
 * authentication_request_callback() is inherited, not copied: when it calls
 * $this->login_user(), PHP dispatches to the override below. New users are
 * handled by filters inside upstream's create_new_user(), existing users by
 * that override.
 */
class Hitobito_Client_Wrapper extends Hitobito_Oidc_Client_Wrapper {

	/**
	 * Hitobito auth-flow helper.
	 *
	 * @var Hitobito_Auth_Flow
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
	 * @param Hitobito_Oidc_Client          $client   Client instance.
	 * @param Hitobito_Oidc_Option_Settings $settings Settings instance.
	 * @param Hitobito_Oidc_Option_Logger   $logger   Logger instance.
	 */
	public function __construct(
		Hitobito_Oidc_Client $client,
		Hitobito_Oidc_Option_Settings $settings,
		Hitobito_Oidc_Option_Logger $logger
	) {
		parent::__construct( $client, $settings, $logger );
		$this->auth_flow = new Hitobito_Auth_Flow( $settings, $logger );
	}

	/**
	 * Register the wrapper with WordPress.
	 *
	 * The parent uses `new self()`, which would instantiate the upstream class,
	 * so the same hooks are re-registered here with `new static()`. Kept
	 * identical to upstream's register() except the Hitobito section at the end.
	 *
	 * @param Hitobito_Oidc_Client          $client   Client instance.
	 * @param Hitobito_Oidc_Option_Settings $settings Settings instance.
	 * @param Hitobito_Oidc_Option_Logger   $logger   Logger instance.
	 *
	 * @return Hitobito_Client_Wrapper
	 */
	public static function register(
		Hitobito_Oidc_Client $client,
		Hitobito_Oidc_Option_Settings $settings,
		Hitobito_Oidc_Option_Logger $logger
	) {
		$client_wrapper = new static( $client, $settings, $logger );

		// ── Upstream hooks (mirror of parent::register(), kept in sync on upgrade) ──

		if ( $settings->endpoint_end_session ) {
			add_filter( 'allowed_redirect_hosts', array( $client_wrapper, 'update_allowed_redirect_hosts' ), 99, 1 );
			add_filter( 'logout_redirect', array( $client_wrapper, 'get_end_session_logout_redirect_url' ), 99, 3 );
		}

		add_filter( 'hitobito-auth-alter-request', array( $client_wrapper, 'alter_request' ), 10, 2 );

		if ( is_admin() ) {
			add_action( 'wp_ajax_hitobito-auth-authorize', array( $client_wrapper, 'authentication_request_callback' ) );
			add_action( 'wp_ajax_nopriv_hitobito-auth-authorize', array( $client_wrapper, 'authentication_request_callback' ) );
		}

		if ( $settings->alternate_redirect_uri ) {
			add_rewrite_rule( '^hitobito-auth-authorize/?', 'index.php?hitobito-auth-authorize=1', 'top' );
			add_rewrite_tag( '%hitobito-auth-authorize%', '1' );
			add_action( 'parse_request', array( $client_wrapper, 'alternate_redirect_uri_parse_request' ) );
		}

		// Realigned with upstream in 3.11.3; the old form ignored this setting.
		if ( $settings->token_refresh_enable ) {
			add_action( 'init', array( $client_wrapper, 'ensure_tokens_still_fresh' ) );
		}

		// ── Hitobito-specific hooks: NEW-user creation ────────────────────────────
		// Existing-user logic lives in login_user() below.
		add_filter(
			'hitobito-auth-user-creation-test',
			array( $client_wrapper->auth_flow, 'filter_user_creation_test' ),
			10, 2
		);

		add_filter(
			'hitobito-auth-alter-user-data',
			array( $client_wrapper->auth_flow, 'filter_alter_user_data' ),
			10, 2
		);

		add_action(
			'hitobito-auth-user-create',
			array( $client_wrapper, 'on_user_create' ),
			10, 2
		);

		// Pre-computes formats into the claim before upstream reads nickname_key,
		// so composite formats like "{first_name} v/o {nickname}" do not error.
		add_filter(
			'hitobito-auth-alter-user-claim',
			array( $client_wrapper, 'filter_alter_user_claim' ),
			10, 1
		);

		// Refreshes profile fields on every login, so local WP edits do not stick.
		add_action(
			'hitobito-auth-update-user-using-current-claim',
			array( $client_wrapper->auth_flow, 'action_update_user_fields' ),
			10, 2
		);

		// Test Connection: a real OAuth round-trip that stops once a token is
		// obtained - never creates or logs in a user.
		if ( is_admin() ) {
			Hitobito_Connection_Test::register( $client_wrapper, $settings );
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
					'hitobito_id'            => get_user_meta( $user->ID, Hitobito_Auth_Flow::META_HITOBITO_ID, true ),
					'roles_before'           => $roles_before,
					'roles_after'            => $roles_after,
					'roles_changed'          => ( $roles_before !== $roles_after ),
					'role_mapping_bypassed'  => ! empty( $result->context['role_mapping_bypassed'] ),
					'admin_protected'        => ! empty( $result->context['admin_protected'] ),
				),
				'hitobito-login'
			);
		}

		parent::login_user( $user, $token_response, $id_token_claim, $user_claim, $subject_identity );
	}

	/**
	 * Filter callback: hitobito-auth-alter-user-claim.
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
	 * Fired by hitobito-auth-user-create after a new user is inserted.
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
			update_user_meta( $user->ID, Hitobito_Auth_Flow::META_HITOBITO_ID, $hitobito_id );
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

		if ( Hitobito_Connection_Test::is_test_state( $state ) ) {
			Hitobito_Connection_Test::report_failure( $error );
			return; // report_failure() always exits; this satisfies static analysis.
		}

		// Safe without an allowed_redirect_hosts filter: wp_login_url() is always
		// this same site.
		wp_safe_redirect(
			wp_login_url() .
			'?login-error=access-denied' .
			'&message=' . urlencode( __( 'Access denied.', 'hitobito-auth' ) )
		);
		exit;
	}

	/**
	 * Apply the decisions taken by the auth flow to the resolved user.
	 *
	 * @param WP_User                   $user   Target user object.
	 * @param Hitobito_Auth_Flow_Result $result Flow decision result.
	 *
	 * @return void
	 */
	protected function apply_flow_decisions( WP_User $user, Hitobito_Auth_Flow_Result $result ) {
		if ( $result->hitobito_id ) {
			update_user_meta( $user->ID, Hitobito_Auth_Flow::META_HITOBITO_ID, $result->hitobito_id );
		}

		if ( ! $result->should_update_role ) {
			return;
		}

		// Second line of defence besides the auth flow: never touch an admin.
		if ( Hitobito_Auth_Flow::is_protected_user( $user ) ) {
			return;
		}

		$roles = array_values(
			array_filter(
				$result->target_roles,
				function ( $role ) {
					return '' !== $role && Hitobito_Auth_Flow::ROLE_NONE !== $role && Hitobito_Auth_Flow::is_assignable_role( $role );
				}
			)
		);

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
	 * @param Hitobito_Auth_Flow_Result $result Flow result.
	 *
	 * @return WP_Error
	 */
	protected function flow_result_to_error( Hitobito_Auth_Flow_Result $result ) {
		$code = $result->error_code    ? $result->error_code    : 'hitobito-flow-denied';
		$msg  = $result->error_message ? $result->error_message : __( 'Login denied by Hitobito role mapping.', 'hitobito-auth' );
		return new WP_Error( $code, $msg );
	}
}

