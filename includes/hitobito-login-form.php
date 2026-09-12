<?php
/**
 * Hitobito login form. Overrides only register() and make_error_output();
 * everything else is inherited unchanged.
 *
 * @package   MiData Auth
 * @category  Login
 * @author    Pfadi Laupen
 * @copyright 2025 Pfadi Laupen
 * @license   http://www.gnu.org/licenses/gpl-2.0.txt GPL-2.0+
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Hitobito_Login_Form class.
 */
class Hitobito_Login_Form extends OpenID_Connect_Generic_Login_Form {

	/**
	 * Register the login form with WordPress.
	 *
	 * Uses `new static()` so the subclass is instantiated, not the parent.
	 *
	 * @param OpenID_Connect_Generic_Option_Settings $settings       Plugin settings.
	 * @param OpenID_Connect_Generic_Client_Wrapper  $client_wrapper Plugin client wrapper.
	 * @param OpenID_Connect_Generic_Client          $client         Plugin client.
	 *
	 * @return void
	 */
	public static function register( $settings, $client_wrapper, $client ) {
		$login_form = new static( $settings, $client_wrapper, $client );

		add_filter( 'login_message', array( $login_form, 'handle_login_page' ), 99 );
		add_shortcode( 'openid_connect_generic_login_button', array( $login_form, 'make_login_button' ) );

		$login_form->handle_redirect_login_type_auto();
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
	public function make_error_output( $error_code, $error_message ) {
		ob_start();

		if ( 'access-denied' === $error_code ) {
			?>
			<div id="login_error" class="notice notice-error" aria-live="polite" role="alert">
				<p><?php esc_html_e( 'Login failed. Please try again, or contact your administrator if this keeps happening.', 'daggerhart-openid-connect-generic' ); ?></p>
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
						esc_html__( 'Error (%1$s)', 'daggerhart-openid-connect-generic' ),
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

