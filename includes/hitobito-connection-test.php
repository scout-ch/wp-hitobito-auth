<?php
/**
 * Hitobito connection test.
 *
 * @package   MiData Auth
 * @category  Authentication
 * @author    Pfadi Laupen
 * @copyright 2025 Pfadi Laupen
 * @license   http://www.gnu.org/licenses/gpl-2.0.txt GPL-2.0+
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Hitobito_Connection_Test class.
 */
class Hitobito_Connection_Test {

	/**
	 * Nonce action, shared by the button's data-nonce and check_ajax_referer().
	 */
	const NONCE_ACTION = 'hitobito_test_connection';

	/**
	 * Client wrapper, used to build an authentication URL from saved settings.
	 *
	 * @var Hitobito_Client_Wrapper
	 */
	private static $client_wrapper;

	/**
	 * Plugin settings; passed separately since the wrapper's is protected.
	 *
	 * @var OpenID_Connect_Generic_Option_Settings
	 */
	private static $settings;

	/**
	 * Register hooks.
	 *
	 * @param Hitobito_Client_Wrapper                $client_wrapper The client wrapper instance.
	 * @param OpenID_Connect_Generic_Option_Settings $settings       The plugin settings.
	 *
	 * @return void
	 */
	public static function register( Hitobito_Client_Wrapper $client_wrapper, OpenID_Connect_Generic_Option_Settings $settings ) {
		self::$client_wrapper = $client_wrapper;
		self::$settings       = $settings;

		add_action( 'wp_ajax_hitobito_test_connection', array( __CLASS__, 'ajax_start' ) );

		add_filter( 'openid-connect-modify-token-response-before-validation', array( __CLASS__, 'maybe_report_success' ) );
	}

	/**
	 * Start the test. Never returns on success: redirects the popup to Hitobito.
	 *
	 * @return void
	 */
	public static function ajax_start() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'wordpress-hitobito-login' ), '', array( 'response' => 403 ) );
		}

		check_ajax_referer( self::NONCE_ACTION, 'nonce' );

		$settings = self::$settings;

		if ( empty( $settings->client_id ) || empty( $settings->client_secret ) || empty( $settings->endpoint_login ) ) {
			self::render_result(
				false,
				__( 'Client ID, Client Secret and Login Endpoint URL must all be set (and saved) before testing the connection.', 'wordpress-hitobito-login' )
			);
		}

		// Mark the state as a test, so maybe_report_success() and error_redirect()
		// short-circuit instead of running a real login.
		add_filter( 'openid-connect-generic-new-state-value', array( __CLASS__, 'mark_state_as_test' ) );

		$auth_url = self::$client_wrapper->get_authentication_url();

		// The target is Hitobito's external authorize endpoint, so allow-list that
		// one host rather than dropping wp_safe_redirect()'s check entirely.
		$auth_host = wp_parse_url( $auth_url, PHP_URL_HOST );
		add_filter(
			'allowed_redirect_hosts',
			function ( $hosts ) use ( $auth_host ) {
				$hosts[] = $auth_host;
				return $hosts;
			}
		);

		wp_safe_redirect( $auth_url );
		exit;
	}

	/**
	 * Filter callback: openid-connect-generic-new-state-value.
	 *
	 * @param array $state_value The state's transient payload, keyed by the state string.
	 *
	 * @return array
	 */
	public static function mark_state_as_test( $state_value ) {
		foreach ( $state_value as $state => &$data ) {
			$data['is_connection_test'] = true;
		}
		unset( $data );

		return $state_value;
	}

	/**
	 * Whether the given OAuth state belongs to a connection test.
	 *
	 * @param string $state The state parameter from the callback request.
	 *
	 * @return bool
	 */
	public static function is_test_state( $state ) {
		if ( empty( $state ) ) {
			return false;
		}

		$data = get_transient( 'openid-connect-generic-state--' . $state );

		return is_array( $data ) && ! empty( $data[ $state ]['is_connection_test'] );
	}

	/**
	 * Filter callback: openid-connect-modify-token-response-before-validation.
	 *
	 * A real access_token here already proves the credentials were accepted, so
	 * nothing downstream needs to run.
	 *
	 * @param array|WP_Error $token_response The decoded token response, or an error.
	 *
	 * @return array|WP_Error Unchanged when this is not a test, or the token
	 *                        request itself failed.
	 */
	public static function maybe_report_success( $token_response ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only state lookup, not a form submission.
		$state = isset( $_GET['state'] ) ? sanitize_text_field( wp_unslash( $_GET['state'] ) ) : '';

		if ( ! self::is_test_state( $state ) ) {
			return $token_response;
		}

		if ( is_wp_error( $token_response ) || empty( $token_response['access_token'] ) ) {
			// Falls through to error_redirect(), which also checks is_test_state().
			return $token_response;
		}

		self::render_result( true, __( 'Connection successful — the Client ID and Client Secret were accepted by Hitobito.', 'wordpress-hitobito-login' ) );

		return $token_response; // Unreachable; render_result() exits. Keeps the filter contract honest.
	}

	/**
	 * Report a failed test. Called from Hitobito_Client_Wrapper::error_redirect()
	 * once it has confirmed the failing request was a connection test.
	 *
	 * @param WP_Error $error The error that would otherwise have redirected to wp-login.php.
	 *
	 * @return void
	 */
	public static function report_failure( $error ) {
		self::render_result(
			false,
			sprintf(
				/* translators: %1$s: error code (e.g. invalid_client), %2$s: error message. */
				__( 'Connection failed: %1$s — %2$s', 'wordpress-hitobito-login' ),
				$error->get_error_code(),
				$error->get_error_message()
			)
		);
	}

	/**
	 * Render a self-contained result page in the Test Connection popup and exit.
	 * Posts the result to the opener via postMessage, and shows it in the popup
	 * too in case there is no opener to reach.
	 *
	 * @param bool   $success Whether the test succeeded.
	 * @param string $message Human-readable result message.
	 *
	 * @return void
	 */
	private static function render_result( $success, $message ) {
		$color = $success ? '#00a32a' : '#d63638';
		$label = $success ? __( 'Success', 'wordpress-hitobito-login' ) : __( 'Failed', 'wordpress-hitobito-login' );
		?>
		<!DOCTYPE html>
		<html>
		<head>
		<meta charset="utf-8">
		<title><?php echo esc_html( $label ); ?></title>
		<style>
			body { font-family: -apple-system, "Segoe UI", Roboto, sans-serif; margin: 0; padding: 20px; color: #1d2327; background: #f0f0f1; }
			.result { border-left: 4px solid <?php echo esc_attr( $color ); ?>; background: #fff; padding: 12px 16px; border-radius: 2px; }
			.result strong { color: <?php echo esc_attr( $color ); ?>; }
		</style>
		</head>
		<body>
			<div class="result">
				<strong><?php echo esc_html( $label ); ?>:</strong>
				<span><?php echo esc_html( $message ); ?></span>
			</div>
			<script>
				if ( window.opener ) {
					try {
						window.opener.postMessage(
							{ hitobitoConnectionTest: true, success: <?php echo $success ? 'true' : 'false'; ?>, message: <?php echo wp_json_encode( $message ); ?> },
							window.location.origin
						);
					} catch ( e ) {}
				}
			</script>
		</body>
		</html>
		<?php
		exit;
	}
}
