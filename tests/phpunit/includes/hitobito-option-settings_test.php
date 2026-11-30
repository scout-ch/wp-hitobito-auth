<?php
/**
 * Class AuthFlowSync_Option_Settings_Test
 *
 * @package AuthFlow Sync for Hitobito
 */

/**
 * Hitobito default-settings test case.
 *
 * Every default here was a real bug fixed during this fork's own
 * development (see git log) - this test exists so a future edit that
 * silently reverts one of them fails loudly instead of quietly shipping.
 */
class AuthFlowSync_Option_Settings_Test extends WP_UnitTestCase {

	/**
	 * The settings under test.
	 *
	 * @var AuthFlowSync_Option_Settings
	 */
	private $settings;

	/**
	 * Test case setup method.
	 *
	 * @return void
	 */
	public function setUp(): void {
		parent::setUp();
		$this->settings = new AuthFlowSync_Option_Settings();
	}

	/**
	 * Simple Mode must default to on: the Connection tab's advanced fields
	 * (endpoints, login type, ...) are all auto-discovered by Auto-configure,
	 * so a fresh install showing the full advanced field list first only
	 * invites hand-editing fields that do not need touching.
	 *
	 * @group SettingsDefaults
	 *
	 * @return void
	 */
	public function test_simple_settings_defaults_on() {
		$this->assertEquals( 1, $this->settings->simple_settings );
	}

	/**
	 * The default scope must include `openid`, not just `with_roles`.
	 * Without it, Hitobito treats the request as plain OAuth2 rather than
	 * OpenID Connect, never issues an authorization code, and login fails
	 * with an empty `code` and "Invalid token response" - a symptom that
	 * points nowhere near the real cause.
	 *
	 * @group SettingsDefaults
	 *
	 * @return void
	 */
	public function test_default_scope_includes_openid() {
		$scopes = explode( ' ', $this->settings->scope );

		$this->assertContains( 'openid', $scopes );
		$this->assertContains( 'with_roles', $scopes );
	}

	/**
	 * Logging must default to Basic (1), not Off (0), so a fresh install
	 * has useful login history (who logged in, which roles changed) without
	 * an admin needing to find and enable it first.
	 *
	 * @group SettingsDefaults
	 *
	 * @return void
	 */
	public function test_log_level_defaults_to_basic() {
		$this->assertEquals( 1, $this->settings->log_level );
	}

	/**
	 * enable_logging is kept in sync with log_level for upstream
	 * compatibility (the upstream log table/UI reads enable_logging, not
	 * log_level). If it defaults to off while log_level defaults to Basic,
	 * the two defaults disagree with each other from a fresh install.
	 *
	 * @group SettingsDefaults
	 *
	 * @return void
	 */
	public function test_enable_logging_matches_log_level_default() {
		$this->assertEquals( 1, $this->settings->enable_logging );
	}

	/**
	 * The default username format must be based on the Hitobito ID, which
	 * is unique per person - not on something like a nickname, which is
	 * not guaranteed unique and would otherwise rely entirely on the
	 * increment-on-collision logic in AuthFlowSync_Auth_Flow::filter_alter_user_data().
	 *
	 * @group SettingsDefaults
	 *
	 * @return void
	 */
	public function test_default_username_format_is_id_based() {
		$this->assertStringContainsString( '{id}', $this->settings->username_format );
	}

	/**
	 * Preselection: a selected instance without configured endpoints uses
	 * Hitobito's standard endpoints of that instance.
	 *
	 * @group Preselection
	 *
	 * @return void
	 */
	public function test_instance_preselection_fills_empty_endpoints() {
		update_option( AuthFlowSync_Oidc_Option_Settings::OPTION_NAME, array( 'endpoint_url' => 'pbs_test' ) );
		$settings = new AuthFlowSync_Option_Settings();

		$this->assertSame( 'https://pbs.puzzle.ch/oauth/authorize', $settings->endpoint_login );
		$this->assertSame( 'https://pbs.puzzle.ch/oauth/token', $settings->endpoint_token );
		$this->assertSame( 'https://pbs.puzzle.ch/oauth/userinfo', $settings->endpoint_userinfo );
		$this->assertSame( 'https://pbs.puzzle.ch/oidc/logout', $settings->endpoint_end_session );
		$this->assertSame( 'https://pbs.puzzle.ch/oauth/discovery/keys', $settings->endpoint_jwks );
		$this->assertSame( '', (string) $settings->issuer );

		delete_option( AuthFlowSync_Oidc_Option_Settings::OPTION_NAME );
	}

	/**
	 * Configured endpoints win; custom URLs get https; derived values are not saved.
	 *
	 * @group Preselection
	 *
	 * @return void
	 */
	public function test_instance_preselection_keeps_configured_endpoints_and_is_not_saved() {
		update_option(
			AuthFlowSync_Oidc_Option_Settings::OPTION_NAME,
			array(
				'endpoint_url'   => 'hitobito.example.org',
				'endpoint_login' => 'https://login.example.org/authorize',
			)
		);
		$settings = new AuthFlowSync_Option_Settings();

		$this->assertSame( 'https://login.example.org/authorize', $settings->endpoint_login );
		$this->assertSame( 'https://hitobito.example.org/oauth/token', $settings->endpoint_token );

		$settings->save();
		$stored = get_option( AuthFlowSync_Oidc_Option_Settings::OPTION_NAME );
		$this->assertSame( 'https://login.example.org/authorize', $stored['endpoint_login'] );
		$this->assertSame( '', $stored['endpoint_token'] );
		$this->assertSame( 'https://hitobito.example.org/oauth/token', $settings->endpoint_token, 'still derived in memory after save()' );

		delete_option( AuthFlowSync_Oidc_Option_Settings::OPTION_NAME );
	}

	/**
	 * Instances can be added by filter; unknown values that are no URL resolve to nothing.
	 *
	 * @group Preselection
	 *
	 * @return void
	 */
	public function test_instance_base_urls() {
		$add = function ( $map ) {
			$map['cevi'] = 'https://db.cevi.ch';
			return $map;
		};
		add_filter( 'authflowsync_endpoint_url_base_map', $add );

		$this->assertSame( 'https://db.cevi.ch/', AuthFlowSync_Option_Settings::resolve_instance_base_url( 'cevi' ) );
		$this->assertSame( 'https://db.scout.ch/', AuthFlowSync_Option_Settings::resolve_instance_base_url( 'pbs_prod' ) );
		$this->assertSame( '', AuthFlowSync_Option_Settings::resolve_instance_base_url( '' ) );
		$this->assertSame( '', AuthFlowSync_Option_Settings::resolve_instance_base_url( 'not a url' ) );

		remove_filter( 'authflowsync_endpoint_url_base_map', $add );
	}
}
