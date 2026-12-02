<?php
/**
 * Class AuthFlowSync_Role_Guard_Test
 *
 * @package AuthFlow Sync for Hitobito
 */

/**
 * Which roles count as privileged, and how the settings page offers and
 * stores rules for them.
 */
class AuthFlowSync_Role_Guard_Test extends WP_UnitTestCase {

	/**
	 * Remove test roles and settings.
	 *
	 * @return void
	 */
	public function tearDown(): void {
		remove_role( 'site_manager' );
		remove_role( 'plugin_installer' );
		remove_role( 'club_member' );
		delete_option( AuthFlowSync_Oidc_Option_Settings::OPTION_NAME );
		parent::tearDown();
	}

	/**
	 * WordPress' own roles: only Administrator is privileged.
	 */
	public function test_core_roles() {
		$this->assertTrue( AuthFlowSync_Role_Guard::is_privileged_role( 'administrator' ) );
		foreach ( array( 'editor', 'author', 'contributor', 'subscriber' ) as $role ) {
			$this->assertFalse( AuthFlowSync_Role_Guard::is_privileged_role( $role ), $role );
			$this->assertTrue( AuthFlowSync_Role_Guard::is_assignable( $role ), $role );
		}
		$this->assertFalse( AuthFlowSync_Role_Guard::is_assignable( 'administrator' ) );
	}

	/**
	 * Custom roles are judged by their capabilities, not their name.
	 */
	public function test_custom_roles_are_judged_by_capabilities() {
		add_role( 'site_manager', 'Site Manager', array( 'read' => true, 'manage_options' => true ) );
		add_role( 'plugin_installer', 'Plugin Installer', array( 'read' => true, 'install_plugins' => true ) );
		add_role( 'club_member', 'Club Member', array( 'read' => true, 'edit_posts' => true ) );

		$this->assertSame( 'manage_options', AuthFlowSync_Role_Guard::privileged_capability_of_role( 'site_manager' ) );
		$this->assertSame( 'install_plugins', AuthFlowSync_Role_Guard::privileged_capability_of_role( 'plugin_installer' ) );
		$this->assertTrue( AuthFlowSync_Role_Guard::is_assignable( 'club_member' ) );
	}

	/**
	 * "None" may be mapped; empty and unknown roles may not.
	 */
	public function test_none_empty_and_unknown_roles() {
		$this->assertTrue( AuthFlowSync_Role_Guard::is_assignable( AuthFlowSync_Auth_Flow::ROLE_NONE ) );
		$this->assertFalse( AuthFlowSync_Role_Guard::is_assignable( '' ) );
		$this->assertFalse( AuthFlowSync_Role_Guard::is_assignable( 'no_such_role' ) );
		$this->assertFalse( AuthFlowSync_Role_Guard::is_privileged_role( 'no_such_role' ) );
	}

	/**
	 * Privileged roles the user has stay (first); privileged targets are
	 * dropped; "None" and duplicates never end up in the list.
	 */
	public function test_merge_roles() {
		$this->assertSame(
			array( 'administrator', 'editor' ),
			AuthFlowSync_Role_Guard::merge_roles( array( 'author', 'administrator' ), array( 'editor', 'administrator', 'none', 'editor' ) )
		);
		$this->assertSame( array( 'administrator' ), AuthFlowSync_Role_Guard::merge_roles( array( 'administrator', 'author' ), array() ) );
		$this->assertSame( array(), AuthFlowSync_Role_Guard::merge_roles( array( 'author' ), array( 'administrator' ) ) );
	}

	/**
	 * A user holding a privileged role is a privileged user.
	 */
	public function test_privileged_user() {
		$admin  = self::factory()->user->create_and_get( array( 'role' => 'administrator' ) );
		$editor = self::factory()->user->create_and_get( array( 'role' => 'editor' ) );

		$this->assertTrue( AuthFlowSync_Role_Guard::is_privileged_user( $admin ) );
		$this->assertFalse( AuthFlowSync_Role_Guard::is_privileged_user( $editor ) );
	}

	// ── Settings page ────────────────────────────────────────────────────────

	/**
	 * A settings page on stored settings.
	 *
	 * @param array<string,mixed> $stored Stored settings.
	 *
	 * @return AuthFlowSync_Settings_Page
	 */
	private function make_page( array $stored ) {
		update_option( AuthFlowSync_Oidc_Option_Settings::OPTION_NAME, $stored );
		$settings = new AuthFlowSync_Option_Settings();
		$logger   = new AuthFlowSync_Option_Logger( AuthFlowSync_Option_Logger::LEVEL_OFF, 10 );

		return new AuthFlowSync_Settings_Page( $settings, $logger );
	}

	/**
	 * Saving refuses a rule to a privileged role, keeps the others, and says why.
	 */
	public function test_save_refuses_rules_to_privileged_roles() {
		global $wp_settings_errors;
		$wp_settings_errors = array();

		$page    = $this->make_page( array( 'endpoint_url' => 'pbs_prod' ) );
		$options = $page->sanitize_settings(
			array(
				'endpoint_url'           => 'pbs_prod',
				'hitobito_role_mappings' => array(
					array( 'group' => '10', 'role' => '*', 'wp_role' => 'editor' ),
					array( 'group' => '20', 'role' => '*', 'wp_role' => 'administrator' ),
					array( 'group' => '30', 'role' => '*', 'wp_role' => 'none' ),
				),
			)
		);

		$this->assertSame( array( 'editor', 'none' ), array_column( $options['hitobito_role_mappings'], 'wp_role' ) );

		$codes = array_column( get_settings_errors(), 'code' );
		$this->assertContains( 'authflowsync-privileged-role-mapping', $codes );
	}

	/**
	 * The dropdown lists privileged roles last and disabled; a stored rule to
	 * one is marked.
	 */
	public function test_dropdown_greys_out_privileged_roles() {
		$page = $this->make_page(
			array(
				'endpoint_url'           => 'pbs_prod',
				'hitobito_role_mappings' => array(
					array( 'group' => '20', 'role' => '*', 'wp_role' => 'administrator', 'priority' => 1 ),
				),
			)
		);

		ob_start();
		$page->do_role_mappings( array( 'key' => 'hitobito_role_mappings', 'description' => '' ) );
		$html = ob_get_clean();

		$this->assertMatchesRegularExpression( '/<option value="administrator"[^>]*disabled[^>]*data-privileged="1"/s', $html );
		$this->assertDoesNotMatchRegularExpression( '/<option value="editor"[^>]*disabled/s', $html );
		$this->assertStringContainsString( 'hitobito-mapping-privileged', $html );

		// Within one select: editor is offered before administrator.
		preg_match( '/<select.*?<\/select>/s', $html, $select );
		$this->assertLessThan( strpos( $select[0], 'value="administrator"' ), strpos( $select[0], 'value="editor"' ) );
	}

	/**
	 * Removing every rule and saving stores no rules (instead of keeping the
	 * old ones or bringing the default back).
	 */
	public function test_save_with_all_rules_removed_stores_none() {
		$page    = $this->make_page(
			array(
				'endpoint_url'           => 'pbs_prod',
				'hitobito_role_mappings' => array(
					array( 'group' => '10', 'role' => '*', 'wp_role' => 'editor', 'priority' => 1 ),
				),
			)
		);
		$options = $page->sanitize_settings(
			array(
				'endpoint_url'                     => 'pbs_prod',
				'hitobito_role_mappings_submitted' => '1',
			)
		);

		$this->assertSame( array(), $options['hitobito_role_mappings'] );
		$this->assertArrayNotHasKey( 'hitobito_role_mappings_submitted', $options );
	}

	/**
	 * The dropdown groups its choices: Login (No role, Decline login),
	 * WordPress roles, and roles with admin rights.
	 */
	public function test_dropdown_groups() {
		$page = $this->make_page( array( 'endpoint_url' => 'pbs_prod' ) );

		ob_start();
		$page->do_role_mappings( array( 'key' => 'hitobito_role_mappings', 'description' => '' ) );
		$html = ob_get_clean();
		preg_match( '/<select.*?<\/select>/s', $html, $select );

		$this->assertMatchesRegularExpression( '/<optgroup label="Login">.*value="no_role".*value="none".*<\/optgroup>/s', $select[0] );
		$this->assertMatchesRegularExpression( '/<optgroup label="WordPress role">.*value="editor".*<\/optgroup>/s', $select[0] );
		$this->assertMatchesRegularExpression( '/<optgroup label="Not assignable \(admin rights\)">.*value="administrator".*<\/optgroup>/s', $select[0] );
		$this->assertStringContainsString( 'selected', substr( $select[0], strpos( $select[0], 'value="no_role"' ), 80 ), 'the default rule selects No role' );
	}

	/**
	 * Impact levels used by the tiered warnings.
	 */
	public function test_impact_levels() {
		$this->assertSame( 'none', AuthFlowSync_Role_Guard::impact_of( AuthFlowSync_Auth_Flow::ROLE_NO_ROLE ) );
		$this->assertSame( 'none', AuthFlowSync_Role_Guard::impact_of( AuthFlowSync_Auth_Flow::ROLE_DECLINE ) );
		$this->assertSame( 'none', AuthFlowSync_Role_Guard::impact_of( 'no_such_role' ) );
		$this->assertSame( 'low', AuthFlowSync_Role_Guard::impact_of( 'subscriber' ) );
		$this->assertSame( 'low', AuthFlowSync_Role_Guard::impact_of( 'contributor' ) );
		$this->assertSame( 'medium', AuthFlowSync_Role_Guard::impact_of( 'author' ) );
		$this->assertSame( 'high', AuthFlowSync_Role_Guard::impact_of( 'editor' ) );
		$this->assertSame( 'admin', AuthFlowSync_Role_Guard::impact_of( 'administrator' ) );
	}

	/**
	 * Every option carries its impact for the warnings script.
	 */
	public function test_dropdown_options_carry_impact() {
		$page = $this->make_page( array( 'endpoint_url' => 'pbs_prod' ) );

		ob_start();
		$page->do_role_mappings( array( 'key' => 'hitobito_role_mappings', 'description' => '' ) );
		$html = ob_get_clean();

		$this->assertMatchesRegularExpression( '/value="editor"[^>]*data-impact="high"/s', $html );
		$this->assertMatchesRegularExpression( '/value="no_role"[^>]*data-impact="none"/s', $html );
	}

	/**
	 * A stored list of rules replaces the default as a whole: an empty list
	 * stays empty, and a stored rule is not merged with the default one.
	 */
	public function test_stored_rules_replace_the_default() {
		update_option( AuthFlowSync_Oidc_Option_Settings::OPTION_NAME, array( 'hitobito_role_mappings' => array() ) );
		$this->assertSame( array(), ( new AuthFlowSync_Option_Settings() )->hitobito_role_mappings );

		$rule = array( 'group' => '10', 'role' => 'X', 'wp_role' => 'editor' );
		update_option( AuthFlowSync_Oidc_Option_Settings::OPTION_NAME, array( 'hitobito_role_mappings' => array( $rule ) ) );
		$this->assertSame( array( $rule ), ( new AuthFlowSync_Option_Settings() )->hitobito_role_mappings );
	}
}
