<?php
/**
 * Hitobito connection test.
 *
 * @package   AuthFlow Sync for Hitobito
 * @category  Authentication
 * @author    Pfadi Laupen
 * @copyright 2025 Pfadi Laupen
 * @license   http://www.gnu.org/licenses/gpl-2.0.txt GPL-2.0+
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * AuthFlowSync_Connection_Test class.
 */
class AuthFlowSync_Connection_Test {

	/**
	 * Nonce action, shared by the button's data-nonce and check_ajax_referer().
	 */
	const NONCE_ACTION = 'authflowsync_test_connection';

	/**
	 * Client wrapper, used to build an authentication URL from saved settings.
	 *
	 * @var AuthFlowSync_Client_Wrapper
	 */
	private static $client_wrapper;

	/**
	 * Plugin settings; passed separately since the wrapper's is protected.
	 *
	 * @var AuthFlowSync_Oidc_Option_Settings
	 */
	private static $settings;

	/**
	 * Register hooks.
	 *
	 * @param AuthFlowSync_Client_Wrapper                $client_wrapper The client wrapper instance.
	 * @param AuthFlowSync_Oidc_Option_Settings $settings       The plugin settings.
	 *
	 * @return void
	 */
	public static function register( AuthFlowSync_Client_Wrapper $client_wrapper, AuthFlowSync_Oidc_Option_Settings $settings ) {
		self::$client_wrapper = $client_wrapper;
		self::$settings       = $settings;

		add_action( 'wp_ajax_authflowsync_test_connection', array( __CLASS__, 'ajax_start' ) );

		add_filter( 'authflowsync-modify-token-response-before-validation', array( __CLASS__, 'maybe_report_success' ) );
	}

	/**
	 * Start the test. Never returns on success: redirects the popup to Hitobito.
	 *
	 * @return void
	 */
	public static function ajax_start() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'authflowsync-hitobito' ), '', array( 'response' => 403 ) );
		}

		check_ajax_referer( self::NONCE_ACTION, 'nonce' );

		$settings = self::$settings;

		if ( empty( $settings->client_id ) || empty( $settings->client_secret ) || empty( $settings->endpoint_login ) ) {
			self::render_result(
				false,
				__( 'Client ID, Client Secret and Login Endpoint URL must all be set (and saved) before testing the connection.', 'authflowsync-hitobito' )
			);
		}

		// Mark the state as a test, so maybe_report_success() and error_redirect()
		// short-circuit instead of running a real login.
		add_filter( 'authflowsync-new-state-value', array( __CLASS__, 'mark_state_as_test' ) );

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
	 * Filter callback: authflowsync-new-state-value.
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

		$data = get_transient( 'authflowsync-state--' . $state );

		return is_array( $data ) && ! empty( $data[ $state ]['is_connection_test'] );
	}

	/**
	 * Filter callback: authflowsync-modify-token-response-before-validation.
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

		self::render_result( true, __( 'Connection successful — the Client ID and Client Secret were accepted by Hitobito.', 'authflowsync-hitobito' ) );

		return $token_response; // Unreachable; render_result() exits. Keeps the filter contract honest.
	}

	/**
	 * Report a failed test. Called from AuthFlowSync_Client_Wrapper::error_redirect()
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
				__( 'Connection failed: %1$s — %2$s', 'authflowsync-hitobito' ),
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
		$label = $success ? __( 'Success', 'authflowsync-hitobito' ) : __( 'Failed', 'authflowsync-hitobito' );

		// A standalone page, not wp-admin: register the assets and print them
		// here (no inline style or script tags, per the WordPress.org review).
		wp_register_style(
			'authflowsync-connection-test',
			plugins_url( 'css/hitobito-connection-test.css', dirname( __FILE__ ) ),
			array(),
			AuthFlowSync_Oidc::VERSION
		);
		wp_register_script(
			'authflowsync-connection-test',
			plugins_url( 'includes/js/hitobito-connection-test.js', dirname( __FILE__ ) ),
			array(),
			AuthFlowSync_Oidc::VERSION,
			false
		);
		wp_add_inline_script(
			'authflowsync-connection-test',
			'window.authflowsyncConnectionTestResult = ' . wp_json_encode(
				array(
					'success' => (bool) $success,
					'message' => (string) $message,
				)
			) . ';',
			'before'
		);
		?>
		<!DOCTYPE html>
		<html>
		<head>
		<meta charset="utf-8">
		<title><?php echo esc_html( $label ); ?></title>
		<?php wp_print_styles( 'authflowsync-connection-test' ); ?>
		</head>
		<body>
			<div class="result<?php echo $success ? ' is-success' : ''; ?>">
				<strong><?php echo esc_html( $label ); ?>:</strong>
				<span><?php echo esc_html( $message ); ?></span>
			</div>
			<?php wp_print_scripts( 'authflowsync-connection-test' ); ?>
		</body>
		</html>
		<?php
		exit;
	}
}
