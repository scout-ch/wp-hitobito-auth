<?php
/**
 * Class AuthFlowSync_Settings_Page_Test
 *
 * @package AuthFlow Sync for Hitobito
 */

/**
 * Saving the settings page: instance preselection and the login button fields.
 */
class AuthFlowSync_Settings_Page_Test extends WP_UnitTestCase {

	/**
	 * Discovery URLs requested during the test.
	 *
	 * @var array<string>
	 */
	private $requests = array();

	/**
	 * Fake the discovery documents of two instances.
	 *
	 * @return void
	 */
	public function setUp(): void {
		parent::setUp();
		$this->requests = array();
		add_filter( 'pre_http_request', array( $this, 'fake_discovery' ), 10, 3 );
	}

	/**
	 * Clean up.
	 *
	 * @return void
	 */
	public function tearDown(): void {
		remove_filter( 'pre_http_request', array( $this, 'fake_discovery' ), 10 );
		delete_option( AuthFlowSync_Oidc_Option_Settings::OPTION_NAME );
		parent::tearDown();
	}

	/**
	 * Answer discovery requests: pbs.puzzle.ch works, everything else is down.
	 *
	 * @param mixed  $response Short-circuit value.
	 * @param array  $args     Request arguments.
	 * @param string $url      Request URL.
	 *
	 * @return array|WP_Error
	 */
	public function fake_discovery( $response, $args, $url ) {
		$this->requests[] = $url;
		if ( 'https://pbs.puzzle.ch/.well-known/openid-configuration' !== $url ) {
			return new WP_Error( 'http_request_failed', 'unreachable' );
		}

		return array(
			'headers'  => array(),
			'body'     => wp_json_encode(
				array(
					'issuer'                 => 'https://pbs.puzzle.ch',
					'authorization_endpoint' => 'https://pbs.puzzle.ch/oauth/authorize',
					'token_endpoint'         => 'https://pbs.puzzle.ch/oauth/token',
					'userinfo_endpoint'      => 'https://pbs.puzzle.ch/oauth/userinfo',
					'end_session_endpoint'   => 'https://pbs.puzzle.ch/oidc/logout',
					'jwks_uri'               => 'https://pbs.puzzle.ch/oauth/discovery/keys',
				)
			),
			'response' => array(
				'code'    => 200,
				'message' => 'OK',
			),
			'cookies'  => array(),
		);
	}

	/**
	 * A settings page on the given stored settings.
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
	 * Login button colours and icon are validated on save.
	 *
	 * @group LoginButton
	 *
	 * @return void
	 */
	public function test_login_button_fields_are_sanitized() {
		$page = $this->make_page( array( 'endpoint_url' => 'pbs_prod', 'simple_settings' => 1 ) );

		$options = $page->sanitize_settings(
			array(
				'simple_settings'               => 1,
				'endpoint_url'                  => 'pbs_prod',
				'login_button_color_text'       => '#FFF',
				'login_button_color_background' => 'red;}body{display:none',
				'login_button_icon'             => 'https://site.example.org/x.svg")',
			)
		);

		$this->assertSame( '#FFF', $options['login_button_color_text'] );
		$this->assertSame( '', $options['login_button_color_background'] );
		$this->assertSame( '', $options['login_button_icon'] );
		$this->assertContains( 'login_button_icon', wp_list_pluck( get_settings_errors( AuthFlowSync_Oidc_Option_Settings::OPTION_NAME ), 'code' ) );
	}
}
