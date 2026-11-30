<?php
/**
 * Class AuthFlowSync_Role_Mapping_Flow_Test
 *
 * @package AuthFlow Sync for Hitobito
 */

/**
 * Client wrapper that records a refused login instead of redirecting and
 * exiting, so a test can look at the outcome.
 */
class AuthFlowSync_Test_Recording_Client_Wrapper extends AuthFlowSync_Client_Wrapper {

	/**
	 * The error the login was refused with, if any.
	 *
	 * @var WP_Error|null
	 */
	public $refused = null;

	/**
	 * Record instead of redirect + exit.
	 *
	 * @param WP_Error $error The error.
	 *
	 * @return void
	 */
	public function error_redirect( $error ) {
		$this->refused = $error;
	}
}

/**
 * One test per path of the login flow diagram in README.md. The test names
 * carry the diagram's node letters.
 */
class AuthFlowSync_Role_Mapping_Flow_Test extends WP_UnitTestCase {

	const LEADER = array(
		'group_id'   => 10,
		'group_name' => 'Pfadi Test',
		'role_class' => 'Group::Abteilung::Abteilungsleitung',
		'role_name'  => 'Abteilungsleitung',
	);

	const BLOCKED = array(
		'group_id'   => 30,
		'group_name' => 'Gesperrt',
		'role_class' => 'Group::Test::Gesperrt',
		'role_name'  => 'Gesperrt',
	);

	const GUEST = array(
		'group_id'   => 40,
		'group_name' => 'Gäste',
		'role_class' => 'Group::Test::Gast',
		'role_name'  => 'Gast',
	);

	const UNMAPPED = array(
		'group_id'   => 99,
		'group_name' => 'Elsewhere',
		'role_class' => 'Group::Test::Other',
		'role_name'  => 'Other',
	);

	/**
	 * @var AuthFlowSync_Test_Recording_Client_Wrapper
	 */
	private $wrapper;

	/**
	 * Fresh settings and a wrapper registered on them. WP_UnitTestCase restores
	 * all hooks after each test.
	 *
	 * @return void
	 */
	public function setUp(): void {
		parent::setUp();
		$this->wrapper = $this->make_wrapper( array() );
	}

	/**
	 * Build a recording wrapper on the given settings, with only its own
	 * Hitobito hooks registered.
	 *
	 * @param array<string,mixed> $overrides Settings on top of the defaults below.
	 *
	 * @return AuthFlowSync_Test_Recording_Client_Wrapper
	 */
	private function make_wrapper( array $overrides ) {
		$values = array_merge(
			array(
				'create_if_does_not_exist' => 1,
				'hitobito_role_mappings'   => array(
					array(
						'group'    => '10',
						'role'     => '*',
						'wp_role'  => 'editor',
						'priority' => 2,
					),
					array(
						'group'    => '30',
						'role'     => '*',
						'wp_role'  => AuthFlowSync_Auth_Flow::ROLE_DECLINE,
						'priority' => 1,
					),
					array(
						'group'    => '40',
						'role'     => '*',
						'wp_role'  => AuthFlowSync_Auth_Flow::ROLE_NO_ROLE,
						'priority' => 0,
					),
				),
			),
			$overrides
		);
		update_option( AuthFlowSync_Oidc_Option_Settings::OPTION_NAME, $values );

		foreach ( array(
			'authflowsync-user-creation-test',
			'authflowsync-alter-user-data',
			'authflowsync-user-create',
			'authflowsync-alter-user-claim',
			'authflowsync-update-user-using-current-claim',
		) as $hook ) {
			remove_all_filters( $hook );
		}

		$settings = new AuthFlowSync_Option_Settings();
		$logger   = new AuthFlowSync_Option_Logger( AuthFlowSync_Option_Logger::LEVEL_OFF, 10 );
		$client   = $this->createMock( AuthFlowSync_Oidc_Client::class );

		return AuthFlowSync_Test_Recording_Client_Wrapper::register( $client, $settings, $logger );
	}

	/**
	 * A Hitobito user claim.
	 *
	 * @param string             $id    Hitobito person id.
	 * @param array<int,array>   $roles Hitobito roles.
	 *
	 * @return array<string,mixed>
	 */
	private function claim( $id, array $roles ) {
		return array(
			'sub'        => $id,
			'id'         => (int) $id,
			'first_name' => 'Test',
			'last_name'  => 'Person' . $id,
			'nickname'   => 'Nick' . $id,
			'email'      => 'p' . $id . '@example.test',
			'roles'      => $roles,
		);
	}

	/**
	 * An existing WordPress user linked to a Hitobito id.
	 *
	 * @param string $id   Hitobito person id.
	 * @param string $role WordPress role.
	 *
	 * @return WP_User
	 */
	private function linked_user( $id, $role ) {
		$user = self::factory()->user->create_and_get( array( 'role' => $role ) );
		update_user_meta( $user->ID, AuthFlowSync_Auth_Flow::META_HITOBITO_ID, $id );
		return $user;
	}

	/**
	 * Run the existing-user login and return the reloaded user.
	 *
	 * @param WP_User             $user  The user.
	 * @param array<string,mixed> $claim Hitobito claim.
	 *
	 * @return WP_User
	 */
	private function login_existing( WP_User $user, array $claim ) {
		$this->wrapper->login_user( $user, array( 'expires_in' => 300 ), array(), $claim, $claim['sub'] );
		WP_Session_Tokens::get_instance( $user->ID )->destroy_all();
		wp_clear_auth_cookie();
		return new WP_User( $user->ID );
	}

	// ── New user (diagram C) ─────────────────────────────────────────────────

	/**
	 * C → I: a valid mapping creates the user with the mapped role.
	 */
	public function test_C_I_new_user_with_valid_mapping_is_created_with_that_role() {
		$user = $this->wrapper->create_new_user( '1001', $this->claim( '1001', array( self::LEADER ) ) );

		$this->assertInstanceOf( WP_User::class, $user );
		$this->assertSame( array( 'editor' ), array_values( $user->roles ) );
		$this->assertSame( 'Midata-1001', $user->user_login );
	}

	/**
	 * C → G: no matching mapping, so no account is created.
	 */
	public function test_C_G_new_user_without_matching_mapping_is_refused() {
		$result = $this->wrapper->create_new_user( '1002', $this->claim( '1002', array( self::UNMAPPED ) ) );

		$this->assertWPError( $result );
		$this->assertFalse( get_user_by( 'login', 'Midata-1002' ), 'No account may be created' );
	}

	/**
	 * C → G: no Hitobito roles at all, so no account is created.
	 */
	public function test_C_G_new_user_without_any_role_is_refused() {
		$result = $this->wrapper->create_new_user( '1004', $this->claim( '1004', array() ) );

		$this->assertWPError( $result );
		$this->assertFalse( get_user_by( 'login', 'Midata-1004' ), 'No account may be created' );
	}

	/**
	 * C → H: a mapping to "None" refuses the account.
	 */
	public function test_C_H_new_user_mapped_to_none_is_refused() {
		$result = $this->wrapper->create_new_user( '1003', $this->claim( '1003', array( self::LEADER, self::BLOCKED ) ) );

		$this->assertWPError( $result );
		$this->assertFalse( get_user_by( 'login', 'Midata-1003' ), 'No account may be created' );
	}

	/**
	 * Account creation switched off: refused even with a valid mapping.
	 */
	public function test_new_user_is_refused_when_creation_is_disabled() {
		$this->wrapper = $this->make_wrapper( array( 'create_if_does_not_exist' => 0 ) );

		$result = $this->wrapper->create_new_user( '1005', $this->claim( '1005', array( self::LEADER ) ) );

		$this->assertWPError( $result );
		$this->assertFalse( get_user_by( 'login', 'Midata-1005' ) );
	}

	// ── Existing user (diagram F) ────────────────────────────────────────────

	/**
	 * F → O → P: a valid mapping replaces the user's roles and logs in.
	 */
	public function test_F_O_existing_user_gets_mapped_role() {
		$user = $this->login_existing( $this->linked_user( '2001', 'subscriber' ), $this->claim( '2001', array( self::LEADER ) ) );

		$this->assertNull( $this->wrapper->refused );
		$this->assertSame( array( 'editor' ), array_values( $user->roles ) );
	}

	/**
	 * F → K: a mapping to "None" refuses the login and leaves the roles alone.
	 */
	public function test_F_K_existing_user_mapped_to_none_is_refused_roles_unchanged() {
		$user = $this->login_existing( $this->linked_user( '2002', 'author' ), $this->claim( '2002', array( self::BLOCKED ) ) );

		$this->assertWPError( $this->wrapper->refused );
		$this->assertSame( array( 'author' ), array_values( $user->roles ) );
	}

	/**
	 * F → M → N: no matching mapping strips all roles and refuses the login.
	 */
	public function test_F_M_N_existing_user_without_mapping_is_stripped_and_refused() {
		$user = $this->login_existing( $this->linked_user( '2003', 'editor' ), $this->claim( '2003', array( self::UNMAPPED ) ) );

		$this->assertWPError( $this->wrapper->refused );
		$this->assertSame( array(), array_values( $user->roles ) );
	}

	// ── Privileged users (AuthFlowSync_Role_Guard) ───────────────────────────

	/**
	 * F → O: an administrator keeps Administrator and gets the mapped role.
	 */
	public function test_privileged_user_keeps_privileged_role_and_gets_mapped_role() {
		$user = $this->login_existing( $this->linked_user( '3001', 'administrator' ), $this->claim( '3001', array( self::LEADER ) ) );

		$this->assertNull( $this->wrapper->refused );
		$this->assertSame( array( 'administrator', 'editor' ), array_values( $user->roles ) );
	}

	/**
	 * F → M: no matching mapping removes the other roles, keeps Administrator,
	 * and does not refuse the login.
	 */
	public function test_privileged_user_without_mapping_keeps_privileged_role_and_logs_in() {
		$admin = $this->linked_user( '3002', 'administrator' );
		$admin->add_role( 'author' );

		$user = $this->login_existing( $admin, $this->claim( '3002', array( self::UNMAPPED ) ) );

		$this->assertNull( $this->wrapper->refused );
		$this->assertSame( array( 'administrator' ), array_values( $user->roles ) );
	}

	/**
	 * F → K: "None" does not refuse a privileged user; roles stay as they are.
	 */
	public function test_privileged_user_mapped_to_none_logs_in_unchanged() {
		$admin = $this->linked_user( '3003', 'administrator' );
		$admin->add_role( 'author' );

		$user = $this->login_existing( $admin, $this->claim( '3003', array( self::BLOCKED ) ) );

		$this->assertNull( $this->wrapper->refused );
		$this->assertSame( array( 'administrator', 'author' ), array_values( $user->roles ) );
	}

	/**
	 * A rule to a privileged role (stored before saving refused it) is ignored
	 * at login: it never grants that role.
	 */
	public function test_stored_rule_to_privileged_role_is_ignored() {
		$this->wrapper = $this->make_wrapper(
			array(
				'hitobito_role_mappings' => array(
					array(
						'group'    => '10',
						'role'     => '*',
						'wp_role'  => 'administrator',
						'priority' => 1,
					),
				),
			)
		);

		$new = $this->wrapper->create_new_user( '3004', $this->claim( '3004', array( self::LEADER ) ) );
		$this->assertWPError( $new, 'the only rule is ignored, so there is no mapping' );

		$user = $this->login_existing( $this->linked_user( '3005', 'subscriber' ), $this->claim( '3005', array( self::LEADER ) ) );
		$this->assertWPError( $this->wrapper->refused );
		$this->assertNotContains( 'administrator', $user->roles );
	}

	// ── "No role" ─────────────────────────────────────────────────────────────

	/**
	 * C → I: "No role" creates an account without any role (not the default
	 * role).
	 */
	public function test_new_user_mapped_to_no_role_gets_account_without_role() {
		$user = $this->wrapper->create_new_user( '4001', $this->claim( '4001', array( self::GUEST ) ) );

		$this->assertInstanceOf( WP_User::class, $user );
		$this->assertSame( array(), array_values( ( new WP_User( $user->ID ) )->roles ) );
	}

	/**
	 * F → O: "No role" removes the roles of an existing user and logs them in.
	 */
	public function test_existing_user_mapped_to_no_role_loses_roles_and_logs_in() {
		$user = $this->login_existing( $this->linked_user( '4002', 'editor' ), $this->claim( '4002', array( self::GUEST ) ) );

		$this->assertNull( $this->wrapper->refused );
		$this->assertSame( array(), array_values( $user->roles ) );
	}

	/**
	 * A real role beats "No role" when both match.
	 */
	public function test_role_and_no_role_give_the_role() {
		$user = $this->login_existing( $this->linked_user( '4003', 'subscriber' ), $this->claim( '4003', array( self::GUEST, self::LEADER ) ) );

		$this->assertNull( $this->wrapper->refused );
		$this->assertSame( array( 'editor' ), array_values( $user->roles ) );
	}

	/**
	 * "Decline login" beats every other matching rule.
	 */
	public function test_decline_beats_other_rules() {
		$result = $this->wrapper->create_new_user( '4004', $this->claim( '4004', array( self::LEADER, self::GUEST, self::BLOCKED ) ) );

		$this->assertWPError( $result );
	}

	/**
	 * An administrator mapped to "No role" keeps Administrator.
	 */
	public function test_privileged_user_mapped_to_no_role_keeps_privileged_role() {
		$admin = $this->linked_user( '4005', 'administrator' );
		$admin->add_role( 'author' );

		$user = $this->login_existing( $admin, $this->claim( '4005', array( self::GUEST ) ) );

		$this->assertNull( $this->wrapper->refused );
		$this->assertSame( array( 'administrator' ), array_values( $user->roles ) );
	}

	/**
	 * Fresh install: one catch-all rule to "No role".
	 */
	public function test_default_rule_is_catch_all_no_role() {
		delete_option( AuthFlowSync_Oidc_Option_Settings::OPTION_NAME );
		$settings = new AuthFlowSync_Option_Settings();

		$this->assertSame(
			array(
				array(
					'group'    => '*',
					'role'     => '*',
					'wp_role'  => AuthFlowSync_Auth_Flow::ROLE_NO_ROLE,
					'priority' => 1,
				),
			),
			$settings->hitobito_role_mappings
		);
	}

	// ── Redirect after login ─────────────────────────────────────────────────

	/**
	 * Store a login state as upstream does, run the existing-user login with
	 * it, and return where the login redirects to.
	 *
	 * @param WP_User             $user        The user.
	 * @param array<string,mixed> $claim       Hitobito claim.
	 * @param string              $redirect_to Redirect target stored at login start.
	 * @param string|null         $origin      Origin stored at login start (null: none).
	 *
	 * @return string
	 */
	private function redirect_after_login( WP_User $user, array $claim, $redirect_to, $origin ) {
		$state = 'teststate' . wp_rand();
		$data  = array( 'redirect_to' => $redirect_to );
		if ( null !== $origin ) {
			$data['origin'] = $origin;
		}
		set_transient( 'authflowsync-state--' . $state, array( $state => $data ), 300 );
		$_GET['state'] = $state;

		$this->login_existing( $user, $claim );
		unset( $_GET['state'] );

		$object = get_transient( 'authflowsync-state--' . $state );
		return $object[ $state ]['redirect_to'];
	}

	/**
	 * "No role" cannot use wp-admin: sent back to where the login started.
	 */
	public function test_no_role_user_is_sent_back_instead_of_wp_admin() {
		$origin = home_url( '/members/' );
		$target = $this->redirect_after_login( $this->linked_user( '5001', 'editor' ), $this->claim( '5001', array( self::GUEST ) ), admin_url(), $origin );

		$this->assertSame( $origin, $target );
	}

	/**
	 * Without a stored origin (or an unusable one) the home page is used.
	 */
	public function test_no_role_user_without_origin_goes_home() {
		$this->assertSame( home_url(), $this->redirect_after_login( $this->linked_user( '5002', 'editor' ), $this->claim( '5002', array( self::GUEST ) ), admin_url(), null ) );
		$this->assertSame( home_url(), $this->redirect_after_login( $this->linked_user( '5003', 'editor' ), $this->claim( '5003', array( self::GUEST ) ), admin_url(), admin_url( 'profile.php' ) ) );
		$this->assertSame( home_url(), $this->redirect_after_login( $this->linked_user( '5004', 'editor' ), $this->claim( '5004', array( self::GUEST ) ), admin_url(), 'https://evil.example/' ) );
	}

	/**
	 * A target that is already a page of the site is kept.
	 */
	public function test_no_role_user_keeps_a_site_page_target() {
		$page = home_url( '/news/' );
		$this->assertSame( $page, $this->redirect_after_login( $this->linked_user( '5005', 'editor' ), $this->claim( '5005', array( self::GUEST ) ), $page, home_url( '/other/' ) ) );
	}

	/**
	 * Users who can use wp-admin keep the wp-admin target.
	 */
	public function test_user_with_admin_access_keeps_wp_admin_target() {
		$this->assertSame( admin_url(), $this->redirect_after_login( $this->linked_user( '5006', 'subscriber' ), $this->claim( '5006', array( self::LEADER ) ), admin_url(), home_url( '/members/' ) ) );
	}

	/**
	 * The origin stored at login start: the target if it is a site page,
	 * else the referring page of the site, else the home page.
	 */
	public function test_login_origin_is_remembered() {
		$page = home_url( '/members/' );

		$this->assertSame( $page, $this->wrapper->filter_remember_login_origin( array( 's' => array( 'redirect_to' => $page ) ) )['s']['origin'] );

		$_SERVER['HTTP_REFERER'] = home_url( '/from-here/' );
		$this->assertSame( home_url( '/from-here/' ), $this->wrapper->filter_remember_login_origin( array( 's' => array( 'redirect_to' => admin_url() ) ) )['s']['origin'] );

		$_SERVER['HTTP_REFERER'] = admin_url( 'edit.php' );
		$this->assertSame( home_url(), $this->wrapper->filter_remember_login_origin( array( 's' => array( 'redirect_to' => admin_url() ) ) )['s']['origin'] );

		$_SERVER['HTTP_REFERER'] = 'https://evil.example/';
		$this->assertSame( home_url(), $this->wrapper->filter_remember_login_origin( array( 's' => array( 'redirect_to' => admin_url() ) ) )['s']['origin'] );

		unset( $_SERVER['HTTP_REFERER'] );
	}
}
