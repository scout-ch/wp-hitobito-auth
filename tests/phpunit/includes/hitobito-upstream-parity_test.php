<?php
/**
 * Class AuthFlowSync_Upstream_Parity_Test
 *
 * @package AuthFlow Sync for Hitobito
 */

/**
 * The Hitobito classes replace upstream's register() methods, so a hook that
 * upstream adds or moves to another priority doesn't reach them by itself.
 * These tests fail when that happens.
 *
 * A failure means: add the hook to the Hitobito register(), or, if this plugin
 * leaves it out on purpose, list it here with the reason.
 */
class AuthFlowSync_Upstream_Parity_Test extends WP_UnitTestCase {

	/**
	 * Settings that switch on every optional hook.
	 *
	 * @return AuthFlowSync_Option_Settings
	 */
	private function settings_with_everything_on() {
		$settings = new AuthFlowSync_Option_Settings();

		$settings->endpoint_login         = 'https://hitobito.example.org/oauth/authorize';
		$settings->endpoint_end_session   = 'https://hitobito.example.org/logout';
		$settings->alternate_redirect_uri = 1;
		$settings->token_refresh_enable   = 1;

		return $settings;
	}

	/**
	 * The hooks a callback registers, as "hook, method, priority, arguments".
	 *
	 * @param callable $register Registers the hooks.
	 *
	 * @return string[]
	 */
	private function hooks_added_by( callable $register ) {
		global $wp_filter;

		$before    = $wp_filter;
		$wp_filter = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- restored below.
		try {
			$register();
			$hooks = array();
			foreach ( $wp_filter as $name => $hook ) {
				foreach ( $hook->callbacks as $priority => $callbacks ) {
					foreach ( $callbacks as $callback ) {
						if ( is_array( $callback['function'] ) ) {
							$hooks[] = "$name, {$callback['function'][1]}, $priority, {$callback['accepted_args']}";
						}
					}
				}
			}
		} finally {
			$wp_filter = $before; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		}

		return $hooks;
	}

	/**
	 * Every hook of upstream's client wrapper is registered here too: the
	 * redirect URI callback, logout, token refresh and login state.
	 *
	 * @group UpstreamParity
	 *
	 * @return void
	 */
	public function test_client_wrapper_registers_upstreams_hooks() {
		set_current_screen( 'dashboard' );
		$settings = $this->settings_with_everything_on();
		$client   = $this->createMock( AuthFlowSync_Oidc_Client::class );
		$logger   = $this->createMock( AuthFlowSync_Oidc_Option_Logger::class );

		$upstream = $this->hooks_added_by(
			function () use ( $client, $settings, $logger ) {
				AuthFlowSync_Oidc_Client_Wrapper::register( $client, $settings, $logger );
			}
		);
		$ours     = $this->hooks_added_by(
			function () use ( $client, $settings, $logger ) {
				AuthFlowSync_Client_Wrapper::register( $client, $settings, $logger );
			}
		);

		$this->assertContains( 'wp_ajax_nopriv_authflowsync-authorize, authentication_request_callback, 10, 1', $upstream );
		$this->assertContains( 'parse_request, alternate_redirect_uri_parse_request, 10, 1', $upstream );
		$this->assertSame( array(), array_values( array_diff( $upstream, $ours ) ), 'Upstream hooks missing in AuthFlowSync_Client_Wrapper::register().' );
	}

	/**
	 * Every hook of upstream's login form is registered here too.
	 *
	 * @group UpstreamParity
	 *
	 * @return void
	 */
	public function test_login_form_registers_upstreams_hooks() {
		$settings = $this->settings_with_everything_on();
		$wrapper  = $this->createMock( AuthFlowSync_Oidc_Client_Wrapper::class );
		$client   = $this->createMock( AuthFlowSync_Oidc_Client::class );

		$upstream = $this->hooks_added_by(
			function () use ( $settings, $wrapper, $client ) {
				AuthFlowSync_Oidc_Login_Form::register( $settings, $wrapper, $client );
			}
		);
		$ours     = $this->hooks_added_by(
			function () use ( $settings, $wrapper, $client ) {
				AuthFlowSync_Login_Form::register( $settings, $wrapper, $client );
			}
		);

		$left_out = array(
			// The icon is drawn by css/login-button.css, with its own colours.
			'wp_footer, print_icon_styles, 10, 1',
			'login_footer, print_icon_styles, 10, 1',
		);
		$this->assertContains( 'login_message, handle_login_page, 99, 1', $upstream );
		$this->assertSame( array(), array_values( array_diff( $upstream, $ours, $left_out ) ), 'Upstream hooks missing in AuthFlowSync_Login_Form::register().' );
	}
}
