<?php
/**
 * Class Hitobito_Admin_Protection_Test
 *
 * @package MiData Auth
 */

/**
 * Admin protection in the role mapping.
 *
 * Two guarantees: the roles of a site admin are never changed by a login,
 * and no mapping can grant admin rights, not even one stored in the
 * settings before this check existed.
 */
class Hitobito_Admin_Protection_Test extends WP_UnitTestCase {

	/**
	 * Settings with the mappings under test.
	 *
	 * @var Hitobito_Option_Settings
	 */
	private $settings;

	/**
	 * Flow under test.
	 *
	 * @var Hitobito_Auth_Flow
	 */
	private $flow;

	/**
	 * Test case setup method.
	 *
	 * @return void
	 */
	public function setUp(): void {
		parent::setUp();
		$this->settings = new Hitobito_Option_Settings();
		$this->flow     = new Hitobito_Auth_Flow( $this->settings, new Hitobito_Option_Logger() );
	}

	/**
	 * Store mappings and rebuild the flow, which caches them.
	 *
	 * @param array $mappings Rows as the settings page stores them.
	 *
	 * @return void
	 */
	private function set_mappings( array $mappings ) {
		$this->settings->hitobito_role_mappings = $mappings;
		$this->flow = new Hitobito_Auth_Flow( $this->settings, new Hitobito_Option_Logger() );
	}

	/**
	 * Claim for a person with one Hitobito role.
	 *
	 * @param string $group_id   Group ID.
	 * @param string $role_class Role class.
	 *
	 * @return array
	 */
	private function claim( $group_id = '42', $role_class = 'Group::Abteilung::Abteilungsleitung' ) {
		return array(
			'id'    => '1001',
			'roles' => array(
				array(
					'group_id'   => $group_id,
					'role_class' => $role_class,
				),
			),
		);
	}

	/**
	 * Admin roles are not assignable, normal roles and "None" are.
	 *
	 * @group AdminProtection
	 *
	 * @return void
	 */
	public function test_is_assignable_role() {
		$this->assertFalse( Hitobito_Auth_Flow::is_assignable_role( 'administrator' ) );
		$this->assertTrue( Hitobito_Auth_Flow::is_assignable_role( 'editor' ) );
		$this->assertTrue( Hitobito_Auth_Flow::is_assignable_role( 'subscriber' ) );
		$this->assertTrue( Hitobito_Auth_Flow::is_assignable_role( Hitobito_Auth_Flow::ROLE_NONE ) );
		$this->assertFalse( Hitobito_Auth_Flow::is_assignable_role( 'does-not-exist' ) );
	}

	/**
	 * A custom role that can raise its own rights counts as an admin role.
	 *
	 * @group AdminProtection
	 *
	 * @return void
	 */
	public function test_custom_role_with_promote_users_is_not_assignable() {
		add_role( 'hitobito_test_promoter', 'Promoter', array( 'read' => true, 'promote_users' => true ) );
		$this->assertFalse( Hitobito_Auth_Flow::is_assignable_role( 'hitobito_test_promoter' ) );
		remove_role( 'hitobito_test_promoter' );
	}

	/**
	 * An admin whom no mapping matches keeps their role and may log in.
	 * Without the protection, all roles were removed and login was denied.
	 *
	 * @group AdminProtection
	 *
	 * @return void
	 */
	public function test_admin_without_matching_mapping_is_untouched() {
		$this->set_mappings( array( array( 'group' => '999', 'role' => '*', 'wp_role' => 'editor', 'priority' => 1 ) ) );
		$admin = self::factory()->user->create_and_get( array( 'role' => 'administrator' ) );

		$result = $this->flow->handle_existing_user_login( $admin, $this->claim() );

		$this->assertTrue( $result->is_allowed() );
		$this->assertFalse( $result->should_update_role );
		$this->assertTrue( $result->context['admin_protected'] );
	}

	/**
	 * A "None" mapping does not lock an admin out.
	 *
	 * @group AdminProtection
	 *
	 * @return void
	 */
	public function test_admin_with_none_mapping_is_allowed() {
		$this->set_mappings( array( array( 'group' => '*', 'role' => '*', 'wp_role' => Hitobito_Auth_Flow::ROLE_NONE, 'priority' => 1 ) ) );
		$admin = self::factory()->user->create_and_get( array( 'role' => 'administrator' ) );

		$result = $this->flow->handle_existing_user_login( $admin, $this->claim() );

		$this->assertTrue( $result->is_allowed() );
		$this->assertFalse( $result->should_update_role );
	}

	/**
	 * A mapping that would demote an admin to editor is not applied.
	 *
	 * @group AdminProtection
	 *
	 * @return void
	 */
	public function test_admin_is_not_demoted_by_mapping() {
		$this->set_mappings( array( array( 'group' => '42', 'role' => '*', 'wp_role' => 'editor', 'priority' => 1 ) ) );
		$admin = self::factory()->user->create_and_get( array( 'role' => 'administrator' ) );

		$result = $this->flow->handle_existing_user_login( $admin, $this->claim() );

		$this->assertTrue( $result->is_allowed() );
		$this->assertFalse( $result->should_update_role );
		$this->assertSame( array( 'administrator' ), array_values( get_userdata( $admin->ID )->roles ) );
	}

	/**
	 * Normal users are still mapped as before.
	 *
	 * @group AdminProtection
	 *
	 * @return void
	 */
	public function test_normal_user_is_still_mapped() {
		$this->set_mappings( array( array( 'group' => '42', 'role' => '*', 'wp_role' => 'editor', 'priority' => 1 ) ) );
		$user = self::factory()->user->create_and_get( array( 'role' => 'subscriber' ) );

		$result = $this->flow->handle_existing_user_login( $user, $this->claim() );

		$this->assertTrue( $result->is_allowed() );
		$this->assertTrue( $result->should_update_role );
		$this->assertSame( array( 'editor' ), $result->target_roles );
	}

	/**
	 * A stored mapping to administrator is ignored for existing users: it
	 * behaves as if the row did not exist.
	 *
	 * @group AdminProtection
	 *
	 * @return void
	 */
	public function test_stored_admin_mapping_is_ignored_for_existing_user() {
		$this->set_mappings(
			array(
				array( 'group' => '42', 'role' => '*', 'wp_role' => 'administrator', 'priority' => 2 ),
				array( 'group' => '42', 'role' => '*', 'wp_role' => 'author', 'priority' => 1 ),
			)
		);
		$user = self::factory()->user->create_and_get( array( 'role' => 'subscriber' ) );

		$result = $this->flow->handle_existing_user_login( $user, $this->claim() );

		$this->assertTrue( $result->is_allowed() );
		$this->assertSame( array( 'author' ), $result->target_roles );
	}

	/**
	 * A stored mapping to administrator cannot create a new admin.
	 *
	 * @group AdminProtection
	 *
	 * @return void
	 */
	public function test_stored_admin_mapping_does_not_create_admin() {
		$this->set_mappings( array( array( 'group' => '42', 'role' => '*', 'wp_role' => 'administrator', 'priority' => 1 ) ) );

		$this->assertWPError( $this->flow->filter_user_creation_test( true, $this->claim() ) );

		$user_data = $this->flow->filter_alter_user_data( array(), $this->claim() );
		$this->assertArrayNotHasKey( 'role', $user_data );
	}
}
