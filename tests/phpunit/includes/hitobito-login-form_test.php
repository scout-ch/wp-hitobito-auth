<?php
/**
 * Class AuthFlowSync_Login_Form_Test
 *
 * @package AuthFlow Sync for Hitobito
 */

/**
 * Login button: markup on top of upstream's, colours, icon, shortcode attributes.
 */
class AuthFlowSync_Login_Form_Test extends WP_UnitTestCase {

	/**
	 * Attributes the client wrapper mock was last asked to build a URL for.
	 *
	 * @var array<string,mixed>
	 */
	private $url_atts = array();

	/**
	 * Reset styles and stored settings.
	 *
	 * @return void
	 */
	public function tearDown(): void {
		$GLOBALS['wp_styles'] = null;
		delete_option( AuthFlowSync_Oidc_Option_Settings::OPTION_NAME );
		parent::tearDown();
	}

	/**
	 * A login form on the given stored settings, with a client wrapper mock.
	 *
	 * @param array<string,mixed> $values Stored settings.
	 *
	 * @return AuthFlowSync_Login_Form
	 */
	private function make_form( array $values = array() ) {
		update_option(
			AuthFlowSync_Oidc_Option_Settings::OPTION_NAME,
			array_merge(
				array(
					'endpoint_url'   => '',
					'endpoint_login' => 'https://hitobito.example.org/oauth/authorize',
					'client_id'      => 'client',
					'scope'          => 'openid with_roles',
				),
				$values
			)
		);
		$settings = new AuthFlowSync_Option_Settings();

		$client = $this->createMock( AuthFlowSync_Oidc_Client::class );
		$client->method( 'get_redirect_uri' )->willReturn( 'https://site.example.org/callback' );

		$client_wrapper = $this->createMock( AuthFlowSync_Oidc_Client_Wrapper::class );
		$client_wrapper->method( 'get_redirect_to' )->willReturn( '' );
		$client_wrapper->method( 'get_authentication_url' )->willReturnCallback(
			function ( $atts ) {
				// The real method fills the connection from the settings.
				$this->url_atts = $atts;
				return 'https://hitobito.example.org/oauth/authorize?client_id=client&scope=' . rawurlencode( 'openid with_roles' );
			}
		);

		return new AuthFlowSync_Login_Form( $settings, $client_wrapper, $client );
	}

	/**
	 * The link gets wp-element-button (block themes) and the Hitobito default
	 * text.
	 *
	 * @group LoginButton
	 *
	 * @return void
	 */
	public function test_button_markup_and_default_text() {
		$html = $this->make_form()->make_login_button( '' );

		$this->assertMatchesRegularExpression(
			'#<div class="authflowsync-login-button"[^>]*>\s*<a class="button button-large wp-element-button authflowsync-login-button__link" rel="nofollow" href="https://hitobito\.example\.org/oauth/authorize\?client_id=client&\#038;scope=openid%20with_roles">Login with Hitobito</a>\s*</div>#',
			$html
		);
	}

	/**
	 * The configured text and a shortcode text win over the default.
	 *
	 * @group LoginButton
	 *
	 * @return void
	 */
	public function test_button_text() {
		$this->assertStringContainsString( '>Login with MiData</a>', $this->make_form( array( 'login_button_text' => 'Login with MiData' ) )->make_login_button() );
		$this->assertStringContainsString( '>Hier anmelden</a>', $this->make_form()->make_login_button( array( 'button_text' => 'Hier anmelden' ) ) );
	}

	/**
	 * Shortcode attributes cannot point the login at another IdP or client.
	 *
	 * @group LoginButton
	 *
	 * @return void
	 */
	public function test_shortcode_cannot_change_endpoint_or_client() {
		$form = $this->make_form();
		$html = $form->make_login_button(
			array(
				'endpoint_login' => 'https://evil.example.com/authorize',
				'client_id'      => 'evil',
				'redirect_uri'   => 'https://evil.example.com/cb',
				'scope'          => 'openid evil',
				'button_text'    => 'Login',
			)
		);

		$this->assertStringContainsString( 'href="https://hitobito.example.org/oauth/authorize?client_id=client&#038;', $html );
		// Only these reach get_authentication_url(), which takes everything else from the settings.
		$this->assertSame( array( 'redirect_to', 'acr_values' ), array_keys( $this->url_atts ) );
		$this->assertSame(
			array( 'button_text' => 'x', 'redirect_to' => '/y', 'acr_values' => 'z' ),
			AuthFlowSync_Login_Form::restrict_shortcode_atts( array( 'button_text' => 'x', 'redirect_to' => '/y', 'acr_values' => 'z', 'client_id' => 'evil' ) )
		);
	}

	/**
	 * The icon span appears only with a valid icon URL.
	 *
	 * @group LoginButton
	 *
	 * @return void
	 */
	public function test_icon_span() {
		$with    = $this->make_form( array( 'login_button_icon' => 'https://site.example.org/icon.svg' ) )->make_login_button();
		$without = $this->make_form()->make_login_button();
		$invalid = $this->make_form( array( 'login_button_icon' => 'https://site.example.org/x.svg");}body{display:none' ) )->make_login_button();

		$this->assertStringContainsString( 'authflowsync-login-button__link" rel="nofollow" href="https://hitobito.example.org/oauth/authorize?client_id=client&#038;scope=openid%20with_roles"><span class="authflowsync-login-button__icon" aria-hidden="true"></span>Login with Hitobito</a>', $with );
		$this->assertStringNotContainsString( '__icon', $without );
		$this->assertStringNotContainsString( '__icon', $invalid );
	}

	/**
	 * Rendering enqueues the stylesheet, with the colours as inline CSS.
	 *
	 * @group LoginButton
	 *
	 * @return void
	 */
	public function test_button_enqueues_styles() {
		$this->make_form( array( 'login_button_color_background' => '#123456' ) )->make_login_button();

		$this->assertTrue( wp_style_is( AuthFlowSync_Login_Form::STYLE_HANDLE, 'enqueued' ) );
		$inline = wp_styles()->get_data( AuthFlowSync_Login_Form::STYLE_HANDLE, 'after' );
		$this->assertStringContainsString( 'background:#123456', implode( '', (array) $inline ) );
	}

	/**
	 * No colours, no icon: no CSS, so the theme or login page styles apply.
	 *
	 * @group LoginButton
	 *
	 * @return void
	 */
	public function test_css_empty_without_settings() {
		$this->assertSame( '', AuthFlowSync_Login_Form::get_button_css( array() ) );
		$this->assertSame( '', AuthFlowSync_Login_Form::get_button_css( array( 'login_button_color_text' => 'red', 'login_button_icon' => 'javascript:alert(1)' ) ) );
	}

	/**
	 * Colours, border, hover fallback and icon.
	 *
	 * @group LoginButton
	 *
	 * @return void
	 */
	public function test_css_rules() {
		$css = AuthFlowSync_Login_Form::get_button_css(
			array(
				'login_button_color_text'             => '#ffffff',
				'login_button_color_background'       => '#0a3d62',
				'login_button_color_border'           => '#000',
				'login_button_color_icon'             => '#ffcc00',
				'login_button_color_background_hover' => '#1e5f8a',
				'login_button_icon'                   => 'https://site.example.org/icon.svg',
			)
		);

		$selector = '.authflowsync-login-button .authflowsync-login-button__link';
		$this->assertSame(
			$selector . '{color:#ffffff;background:#0a3d62;border-color:#000;--authflowsync-button-icon:#ffcc00;border-style:solid;border-width:1px;--authflowsync-button-icon-image:url("https://site.example.org/icon.svg")}'
			. $selector . ':hover,' . $selector . ':focus{color:#ffffff;background:#1e5f8a;border-color:#000;--authflowsync-button-icon:#ffcc00}',
			$css
		);
	}

	/**
	 * Without a border colour the border follows the background (per state),
	 * so the secondary button's accent border doesn't show.
	 *
	 * @group LoginButton
	 *
	 * @return void
	 */
	public function test_css_border_follows_background() {
		$css = AuthFlowSync_Login_Form::get_button_css(
			array(
				'login_button_color_background'       => '#632949',
				'login_button_color_background_hover' => '#8c366b',
			)
		);

		$selector = '.authflowsync-login-button .authflowsync-login-button__link';
		$this->assertSame(
			$selector . '{background:#632949;border-color:#632949}'
			. $selector . ':hover,' . $selector . ':focus{background:#8c366b;border-color:#8c366b}',
			$css
		);
	}

	/**
	 * Icon URLs end up in CSS: only plain http(s) URLs pass.
	 *
	 * @group LoginButton
	 *
	 * @return void
	 */
	public function test_sanitize_icon_url() {
		$this->assertSame( 'https://site.example.org/wp-content/uploads/icon.svg', AuthFlowSync_Login_Form::sanitize_icon_url( ' https://site.example.org/wp-content/uploads/icon.svg ' ) );
		$this->assertSame( '', AuthFlowSync_Login_Form::sanitize_icon_url( 'javascript:alert(1)' ) );
		$this->assertSame( '', AuthFlowSync_Login_Form::sanitize_icon_url( 'data:image/svg+xml;base64,PHN2Zz4=' ) );
		$this->assertSame( '', AuthFlowSync_Login_Form::sanitize_icon_url( "https://site.example.org/a'b.svg" ) );
		$this->assertSame( '', AuthFlowSync_Login_Form::sanitize_icon_url( 'https://site.example.org/a(b).svg' ) );
		$this->assertSame( '', AuthFlowSync_Login_Form::sanitize_icon_url( array( 'x' ) ) );
	}
}
