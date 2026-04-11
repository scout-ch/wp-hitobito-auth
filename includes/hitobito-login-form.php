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
	 * For Hitobito flow denials (error code 'access-denied') only a generic
	 * "Access denied." message is shown — no internal error codes or reasons
	 * are exposed to the user.
	 *
	 * For technical/OAuth configuration errors the error code is kept visible
	 * so that administrators can troubleshoot the plugin setup.
	 *
	 * The real error detail is always preserved in the server-side log
	 * regardless of what is shown here.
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
			<div id="login_error" aria-live="polite" role="alert">
				<strong><?php esc_html_e( 'Error', 'daggerhart-openid-connect-generic' ); ?></strong>:
				<?php esc_html_e( 'Access denied.', 'daggerhart-openid-connect-generic' ); ?><br>
			</div>
			<?php
		} else {
			?>
			<div id="login_error" aria-live="polite" role="alert">
				<strong>
				<?php
				printf(
					/* translators: %1$s is the error code from the IDP. */
					esc_html__( 'Error (%1$s)', 'daggerhart-openid-connect-generic' ),
					esc_html( $error_code )
				);
				?>
				</strong>:
				<?php echo esc_html( $error_message ); ?><br>
			</div>
			<?php
		}

		return wp_kses_post( ob_get_clean() );
	}
}

