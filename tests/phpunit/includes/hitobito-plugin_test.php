<?php
/**
 * Class AuthFlowSync_Plugin_Test
 *
 * @package AuthFlow Sync for Hitobito
 */

/**
 * Plugin-level behaviour of the Hitobito layer.
 */
class AuthFlowSync_Plugin_Test extends WP_UnitTestCase {

	/**
	 * The plugin instance loaded by the test bootstrap. The constructor
	 * replaces the singleton, which other tests read.
	 *
	 * @var AuthFlowSync_Oidc
	 */
	private $original_instance;

	/**
	 * Remember the bootstrapped instance.
	 *
	 * @return void
	 */
	public function setUp(): void {
		parent::setUp();
		$this->original_instance = AuthFlowSync_Oidc::instance();
	}

	/**
	 * Put the bootstrapped instance back.
	 *
	 * @return void
	 */
	public function tearDown(): void {
		$property = new ReflectionProperty( AuthFlowSync_Oidc::class, '_instance' );
		$property->setAccessible( true );
		$property->setValue( null, $this->original_instance );
		parent::tearDown();
	}

	/**
	 * Build a plugin instance on fresh settings.
	 *
	 * @param array<string,mixed> $values Stored settings.
	 *
	 * @return array{0: AuthFlowSync_Plugin, 1: AuthFlowSync_Option_Settings}
	 */
	private function make_plugin( array $values ) {
		update_option( AuthFlowSync_Oidc_Option_Settings::OPTION_NAME, $values );
		$settings = new AuthFlowSync_Option_Settings();
		$logger   = new AuthFlowSync_Option_Logger( AuthFlowSync_Option_Logger::LEVEL_OFF, 10 );

		return array( new AuthFlowSync_Plugin( $settings, $logger ), $settings );
	}

	/**
	 * Upstream's 3.11.4 upgrade step compares the stored version with '3.11.4'.
	 * This plugin stores its own 0.x version, so that step would match on every
	 * update: it must not turn PKCE off or enable linking unverified users.
	 *
	 * @group Upgrade
	 *
	 * @return void
	 */
	public function test_upgrade_from_older_fork_version_keeps_security_defaults() {
		update_option( 'authflowsync-plugin-version', '0.0.1' );
		list( $plugin, $settings ) = $this->make_plugin(
			array(
				'enable_pkce'         => 1,
				'link_existing_users' => 1,
			)
		);

		$plugin->upgrade();

		$stored = get_option( AuthFlowSync_Oidc_Option_Settings::OPTION_NAME );
		$this->assertSame( 1, $stored['enable_pkce'] );
		$this->assertArrayNotHasKey( 'link_unverified_users', $stored );
		$this->assertEmpty( $settings->link_unverified_users );
		$this->assertFalse( get_option( AuthFlowSync_Oidc::NOTICE_LINK_UNVERIFIED_OPTION ) );
		$this->assertSame( AuthFlowSync_Oidc::VERSION, get_option( 'authflowsync-plugin-version' ) );
	}

	/**
	 * PKCE is on by default (upstream 3.11.4 default for new installs).
	 *
	 * @group SettingsDefaults
	 *
	 * @return void
	 */
	public function test_pkce_defaults_on_and_unverified_linking_off() {
		list( , $settings ) = $this->make_plugin( array() );

		$this->assertEquals( 1, $settings->enable_pkce );
		$this->assertEquals( 0, $settings->link_unverified_users );
	}

	/**
	 * The token refresh check must be hooked later than init priority 10, where
	 * the plugin registers it: WordPress never calls it at the same priority.
	 *
	 * @group TokenRefresh
	 *
	 * @return void
	 */
	public function test_token_refresh_check_runs_after_registration() {
		$wrapper = $this->original_instance->client_wrapper;

		$this->assertSame( 11, has_action( 'init', array( $wrapper, 'ensure_tokens_still_fresh' ) ) );
	}

	/**
	 * The settings page shows the redirect URI the plugin sends, also with
	 * WordPress in a subdirectory.
	 *
	 * @group SettingsPage
	 *
	 * @return void
	 */
	public function test_settings_page_shows_the_redirect_uri_that_is_sent() {
		update_option( 'siteurl', home_url( '/wp' ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		list( $plugin, $settings ) = $this->make_plugin( array( 'alternate_redirect_uri' => 1 ) );

		$page = new AuthFlowSync_Settings_Page( $settings, new AuthFlowSync_Option_Logger( AuthFlowSync_Option_Logger::LEVEL_OFF, 10 ) );
		ob_start();
		$page->settings_page();
		$html = ob_get_clean();

		$this->assertSame( home_url( '/authflowsync-authorize' ), $plugin->get_redirect_uri( $settings ) );
		$this->assertStringContainsString( home_url( '/authflowsync-authorize' ), $html );
		$this->assertStringNotContainsString( home_url( '/wp/authflowsync-authorize' ), $html );
	}
}
