<?php
/**
 * Hitobito login form. Wraps register(), replaces make_login_button() and
 * make_error_output(); everything else is inherited unchanged.
 *
 * @package   AuthFlow Sync for Hitobito
 * @category  Login
 * @author    Pfadi Laupen
 * @copyright 2025 Pfadi Laupen
 * @license   http://www.gnu.org/licenses/gpl-2.0.txt GPL-2.0+
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * AuthFlowSync_Login_Form class.
 */
class AuthFlowSync_Login_Form extends AuthFlowSync_Oidc_Login_Form {

	/**
	 * Handle of the login button stylesheet.
	 */
	const STYLE_HANDLE = 'authflowsync-login-button';

	/**
	 * Colour settings of the login button: setting key => array( state, CSS property ).
	 * The state is 'normal' or 'hover' (hover covers :focus too); the property
	 * 'icon' is the fill of the icon mask.
	 *
	 * Ported from wp-hitobito-auth's button style settings.
	 *
	 * @var array<string,array{0:string,1:string}>
	 */
	const COLOR_SETTINGS = array(
		'login_button_color_text'             => array( 'normal', 'color' ),
		'login_button_color_background'       => array( 'normal', 'background' ),
		'login_button_color_border'           => array( 'normal', 'border-color' ),
		'login_button_color_icon'             => array( 'normal', 'icon' ),
		'login_button_color_text_hover'       => array( 'hover', 'color' ),
		'login_button_color_background_hover' => array( 'hover', 'background' ),
		'login_button_color_border_hover'     => array( 'hover', 'border-color' ),
		'login_button_color_icon_hover'       => array( 'hover', 'icon' ),
	);

	/**
	 * Register the login form: upstream's hooks, then the button stylesheet.
	 *
	 * Upstream's register() instantiates the class it is called on
	 * (`new static()`), so its login page, shortcode, WooCommerce and password
	 * login hooks all reach this subclass. It returns nothing, so the
	 * stylesheet hook reads the settings directly.
	 *
	 * @param AuthFlowSync_Oidc_Option_Settings $settings       Plugin settings.
	 * @param AuthFlowSync_Oidc_Client_Wrapper  $client_wrapper Plugin client wrapper.
	 * @param AuthFlowSync_Oidc_Client          $client         Plugin client.
	 *
	 * @return void
	 */
	#[\Override]
	public static function register( $settings, $client_wrapper, $client ) {
		// ← Hitobito: on the login page the button is always shown, so the
		// stylesheet goes into the head; elsewhere it is enqueued when the
		// button renders. Added first: upstream's register() may redirect and
		// exit for auto login.
		add_action(
			'login_enqueue_scripts',
			static function () use ( $settings ) {
				self::enqueue_style_for( $settings );
			}
		);

		parent::register( $settings, $client_wrapper, $client );
	}

	/**
	 * Create the login button (link).
	 *
	 * ← Hitobito: replaces upstream's button, whose template can't take the
	 * classes and colours below. Same attributes and filters as upstream's,
	 * plus
	 * - a Hitobito default text,
	 * - the `wp-element-button` class, so block themes style it like their
	 *   own buttons (upstream's `button` class only exists on wp-login.php
	 *   and in some classic themes),
	 * - the optional icon and the configured colours.
	 *
	 * The URL comes from upstream's get_authentication_url(), so the login
	 * itself (state, nonce, PKCE) stays upstream's.
	 *
	 * @param array|string $atts Shortcode attributes ('' when there are none).
	 *
	 * @return string
	 */
	#[\Override]
	public function make_login_button( $atts = array() ) {
		$configured = trim( (string) ( $this->settings->login_button_text ?? '' ) );

		$atts = shortcode_atts(
			array(
				'button_text' => '' !== $configured ? $configured : __( 'Login with Hitobito', 'authflowsync-hitobito' ),
				'redirect_to' => $this->client_wrapper->get_redirect_to(),
				'acr_values'  => $this->settings->acr_values,
				// The shortcode passes "logged-out" (make_login_button_shortcode()); the other placements show the button to everyone.
				'show_to'     => 'everyone',
			),
			self::restrict_shortcode_atts( $atts ),
			'authflowsync_login_button'
		);

		// ← upstream: any value other than "logged-out" shows the button, so a mistyped value never hides it.
		if ( 'logged-out' === strtolower( trim( (string) $atts['show_to'] ) ) && is_user_logged_in() ) {
			return '';
		}

		$text = (string) apply_filters( 'authflowsync-login-button-text', $atts['button_text'] );

		$href = $this->client_wrapper->get_authentication_url(
			array(
				'redirect_to' => $atts['redirect_to'],
				'acr_values'  => $atts['acr_values'],
			)
		);

		$icon = '' !== self::sanitize_icon_url( $this->settings->login_button_icon ?? '' )
			? '<span class="authflowsync-login-button__icon" aria-hidden="true"></span>'
			: '';

		$this->enqueue_button_style();

		return sprintf(
			'<div class="authflowsync-login-button" style="margin: 1em 0; text-align: center;">' . "\n" .
			"\t" . '<a class="button button-large wp-element-button authflowsync-login-button__link" rel="nofollow" href="%1$s">%2$s%3$s</a>' . "\n" .
			'</div>',
			esc_url( $href ),
			$icon,
			esc_html( $text )
		);
	}

	/**
	 * Drop shortcode attributes that would point the login elsewhere.
	 *
	 * ← Hitobito. Upstream's shortcodes accept endpoint_login, client_id,
	 * redirect_uri and scope, so anyone who may write shortcodes (Contributor
	 * and up) could publish a "Login" link to an identity provider of their
	 * choice. The connection is configured on the settings page only; the
	 * text, redirect_to (validated by upstream), acr_values and show_to stay.
	 *
	 * @param array|string $atts Shortcode attributes ('' when there are none).
	 *
	 * @return array<string,mixed>
	 */
	public static function restrict_shortcode_atts( $atts ) {
		$atts = is_array( $atts ) ? $atts : array();

		return array_intersect_key( $atts, array_flip( array( 'button_text', 'redirect_to', 'acr_values', 'show_to' ) ) );
	}

	/**
	 * Enqueue the login button stylesheet with the configured colours.
	 *
	 * Called on login_enqueue_scripts and when the button is rendered. Late
	 * enqueues (a shortcode in a classic theme renders after wp_head) are
	 * printed in the footer by WordPress.
	 *
	 * @return void
	 */
	public function enqueue_button_style() {
		self::enqueue_style_for( $this->settings );
	}

	/**
	 * Enqueue the login button stylesheet for these settings.
	 *
	 * @param AuthFlowSync_Oidc_Option_Settings $settings Plugin settings.
	 *
	 * @return void
	 */
	public static function enqueue_style_for( $settings ) {
		if ( wp_style_is( self::STYLE_HANDLE, 'enqueued' ) ) {
			return;
		}

		wp_register_style(
			self::STYLE_HANDLE,
			plugins_url( 'css/login-button.css', __DIR__ ),
			array(),
			AuthFlowSync_Oidc::VERSION
		);

		$css = self::get_button_css( (array) $settings->get_values() );
		if ( '' !== $css ) {
			wp_add_inline_style( self::STYLE_HANDLE, $css );
		}

		wp_enqueue_style( self::STYLE_HANDLE );
	}

	/**
	 * Build the CSS for the configured button colours and icon.
	 *
	 * Only configured values produce rules, so everything else keeps the
	 * styling of the login page or the theme. Unset hover colours fall back
	 * to the normal ones, otherwise the theme's hover colours would mix in.
	 *
	 * @param array<string,mixed> $values Plugin settings.
	 *
	 * @return string
	 */
	public static function get_button_css( array $values ) {
		$colors = array(
			'normal' => array(),
			'hover'  => array(),
		);
		foreach ( self::COLOR_SETTINGS as $key => list( $state, $property ) ) {
			$color = isset( $values[ $key ] ) ? sanitize_hex_color( (string) $values[ $key ] ) : '';
			if ( ! empty( $color ) ) {
				$colors[ $state ][ $property ] = $color;
			}
		}
		$border_set      = isset( $colors['normal']['border-color'] );
		$colors['hover'] = array_merge( $colors['normal'], $colors['hover'] );

		// Without a border colour the border follows the background, so the
		// accent-coloured border of a secondary .button doesn't show around a
		// coloured button.
		foreach ( array( 'normal', 'hover' ) as $state ) {
			if ( ! isset( $colors[ $state ]['border-color'] ) && isset( $colors[ $state ]['background'] ) ) {
				$colors[ $state ]['border-color'] = $colors[ $state ]['background'];
			}
		}

		$icon_url = self::sanitize_icon_url( $values['login_button_icon'] ?? '' );
		$selector = '.authflowsync-login-button .authflowsync-login-button__link';
		$css      = '';

		foreach ( array( 'normal', 'hover' ) as $state ) {
			$rules = array();
			foreach ( $colors[ $state ] as $property => $color ) {
				$rules[] = ( 'icon' === $property ? '--authflowsync-button-icon' : $property ) . ':' . $color;
			}
			if ( 'normal' === $state ) {
				if ( $border_set ) {
					$rules[] = 'border-style:solid';
					$rules[] = 'border-width:1px';
				}
				if ( '' !== $icon_url ) {
					$rules[] = '--authflowsync-button-icon-image:url("' . $icon_url . '")';
				}
			}
			if ( $rules ) {
				$css .= ( 'normal' === $state ? $selector : "{$selector}:hover,{$selector}:focus" )
					. '{' . implode( ';', $rules ) . '}';
			}
		}

		return $css;
	}

	/**
	 * Validate the login button icon URL.
	 *
	 * The URL ends up inside `url("…")` in CSS, so anything that could close
	 * the string or the function is refused rather than escaped.
	 *
	 * @param mixed $url Stored or submitted value.
	 *
	 * @return string The URL, or '' when unset or not acceptable.
	 */
	public static function sanitize_icon_url( $url ) {
		if ( ! is_string( $url ) || '' === trim( $url ) ) {
			return '';
		}

		$url = esc_url_raw( trim( $url ), array( 'http', 'https' ) );
		if ( '' === $url || preg_match( '/["\'()\\\\\s<>]/', $url ) ) {
			return '';
		}

		return $url;
	}

	/**
	 * Display an error message on the WordPress login screen.
	 *
	 * Denials ('access-denied') show a generic message only, so a denial cannot
	 * be used to fingerprint why. Config errors keep the code visible for
	 * troubleshooting. Full detail always goes to the server-side log.
	 *
	 * @param string $error_code    Short error slug (from ?login-error= URL param).
	 * @param string $error_message Human-readable message (from ?message= URL param).
	 *
	 * @return string
	 */
	#[\Override]
	public function make_error_output( $error_code, $error_message ) {
		ob_start();

		if ( 'access-denied' === $error_code ) {
			?>
			<div id="login_error" class="notice notice-error" aria-live="polite" role="alert">
				<p><?php esc_html_e( 'Login failed. Please try again, or contact your administrator if this keeps happening.', 'authflowsync-hitobito' ); ?></p>
			</div>
			<?php
		} else {
			?>
			<div id="login_error" class="notice notice-error" aria-live="polite" role="alert">
				<p>
					<strong>
					<?php
					printf(
						/* translators: %1$s is the error code from the IDP. */
						esc_html__( 'Error (%1$s)', 'authflowsync-hitobito' ),
						esc_html( $error_code )
					);
					?>
					</strong>: <?php echo esc_html( $error_message ); ?>
				</p>
			</div>
			<?php
		}

		return wp_kses_post( ob_get_clean() );
	}
}
