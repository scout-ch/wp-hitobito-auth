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
	 * Every field that isn't hidden is in a section one of the tabs shows.
	 * Upstream moves and adds settings (3.13 split them into eleven
	 * sections); a field outside the tabs would not be shown, and saving the
	 * page would clear it.
	 *
	 * @group Layout
	 *
	 * @return void
	 */
	public function test_every_field_is_on_a_tab() {
		$page   = $this->make_page( array() );
		$fields = ( function () {
			return $this->get_settings_fields();
		} )->call( $page );

		$off_tab = array();
		foreach ( $fields as $key => $field ) {
			if ( empty( $field['hidden'] ) && ! in_array( $field['section'] ?? '', AuthFlowSync_Settings_Page::TAB_SECTIONS, true ) ) {
				$off_tab[ $key ] = $field['section'] ?? '(none)';
			}
		}

		$this->assertSame( array(), $off_tab, 'Place these fields in AuthFlowSync_Settings_Page::get_field_layout().' );
	}

	/**
	 * Saving a fresh install does not store the endpoints derived from the
	 * preselected instance (they would no longer follow the instance).
	 *
	 * @group Preselection
	 *
	 * @return void
	 */
	public function test_save_does_not_store_derived_endpoints() {
		$page = $this->make_page( array( 'endpoint_url' => 'pbs_prod', 'simple_settings' => 1 ) );

		// The form shows the derived endpoints and submits them back.
		$options = $page->sanitize_settings(
			array(
				'simple_settings' => 1,
				'endpoint_url'    => 'pbs_prod',
				'client_id'       => 'abc',
				'endpoint_login'  => 'https://db.scout.ch/oauth/authorize',
			)
		);

		$this->assertSame( 'abc', $options['client_id'] );
		$this->assertSame( '', $options['endpoint_login'] );
		$this->assertSame( '', $options['endpoint_token'] ?? '' );
		$this->assertSame( array(), $this->requests, 'same instance: no discovery' );
	}

	/**
	 * Choosing another instance in simple mode reads its discovery document.
	 *
	 * @group Preselection
	 *
	 * @return void
	 */
	public function test_instance_change_runs_discovery() {
		$page = $this->make_page(
			array(
				'endpoint_url'    => 'pbs_prod',
				'simple_settings' => 1,
				'endpoint_login'  => 'https://db.scout.ch/oauth/authorize',
				'issuer'          => 'https://db.scout.ch',
			)
		);

		$options = $page->sanitize_settings( array( 'simple_settings' => 1, 'endpoint_url' => 'pbs_test' ) );

		$this->assertSame( array( 'https://pbs.puzzle.ch/.well-known/openid-configuration' ), $this->requests );
		$this->assertSame( 'https://pbs.puzzle.ch/oauth/authorize', $options['endpoint_login'] );
		$this->assertSame( 'https://pbs.puzzle.ch/oauth/discovery/keys', $options['endpoint_jwks'] );
		$this->assertSame( 'https://pbs.puzzle.ch', $options['issuer'] );
	}

	/**
	 * If the new instance can't be read, the old instance's endpoints are
	 * cleared (the standard paths of the new one apply) and a warning is shown.
	 *
	 * @group Preselection
	 *
	 * @return void
	 */
	public function test_instance_change_without_discovery_clears_old_endpoints() {
		$page = $this->make_page(
			array(
				'endpoint_url'    => 'pbs_prod',
				'simple_settings' => 1,
				'endpoint_login'  => 'https://db.scout.ch/oauth/authorize',
				'issuer'          => 'https://db.scout.ch',
			)
		);

		$options = $page->sanitize_settings( array( 'simple_settings' => 1, 'endpoint_url' => 'jubla_prod' ) );

		$this->assertSame( '', $options['endpoint_login'] );
		$this->assertSame( '', $options['issuer'] );
		$errors = wp_list_pluck( get_settings_errors( AuthFlowSync_Oidc_Option_Settings::OPTION_NAME ), 'code' );
		$this->assertContains( 'endpoint_url', $errors );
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
