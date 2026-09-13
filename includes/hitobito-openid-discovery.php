<?php
/**
 * OpenID Connect discovery - auto-configuration from a .well-known endpoint.
 *
 * @package   MiData Auth
 * @category  Settings
 * @author    Pfadi Laupen
 * @copyright 2025 Pfadi Laupen
 * @license   http://www.gnu.org/licenses/gpl-2.0.txt GPL-2.0+
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Hitobito_OpenID_Discovery class.
 *
 * Discovers endpoints from a Hitobito base URL per OpenID Connect Discovery
 * 1.0, so the plugin adapts if Hitobito changes its endpoint structure.
 */
class Hitobito_OpenID_Discovery {

	/**
	 * Register AJAX endpoints for discovery.
	 *
	 * @return void
	 */
	public static function register() {
		add_action( 'wp_ajax_hitobito_discover_endpoints', array( __CLASS__, 'discover_endpoints_ajax' ) );
	}

	/**
	 * AJAX handler: fetch .well-known/openid-configuration and extract endpoints.
	 *
	 * @return void (exits with JSON)
	 */
	public static function discover_endpoints_ajax() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array(
					'code'    => 'forbidden',
					'message' => __( 'Permission denied.', 'wordpress-hitobito-login' ),
				)
			);
		}

		// Verify nonce.
		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'hitobito-discovery' ) ) {
			wp_send_json_error(
				array(
					'code'    => 'invalid-nonce',
					'message' => __( 'Security token invalid. Please reload the page.', 'wordpress-hitobito-login' ),
				)
			);
		}

		// Get and validate base URL.
		if ( ! isset( $_POST['base_url'] ) ) {
			wp_send_json_error(
				array(
					'code'    => 'missing-url',
					'message' => __( 'Base URL is required.', 'wordpress-hitobito-login' ),
				)
			);
		}

		$base_url = sanitize_text_field( wp_unslash( $_POST['base_url'] ) );
		$base_url = self::normalize_url( $base_url );

		if ( ! $base_url ) {
			wp_send_json_error(
				array(
					'code'    => 'invalid-url',
					'message' => __( 'Invalid base URL format.', 'wordpress-hitobito-login' ),
				)
			);
		}

		// Discover endpoints.
		$endpoints = self::discover( $base_url );

		if ( is_wp_error( $endpoints ) ) {
			wp_send_json_error(
				array(
					'code'    => $endpoints->get_error_code(),
					'message' => $endpoints->get_error_message(),
				)
			);
		}

		wp_send_json_success(
			array(
				'endpoints' => $endpoints,
				'base_url'  => $base_url,
			)
		);
	}

	/**
	 * Discover endpoints by fetching the base URL's discovery document.
	 *
	 * @param string $base_url The Hitobito base URL.
	 *
	 * @return array|WP_Error Array of discovered endpoints or error.
	 */
	public static function discover( $base_url ) {
		$base_url = self::normalize_url( $base_url );

		if ( ! $base_url ) {
			return new WP_Error( 'invalid-url', __( 'Invalid URL format.', 'wordpress-hitobito-login' ) );
		}

		$discovery_url = $base_url . '.well-known/openid-configuration';

		// Same SSRF guard as the login flow: wp_safe_remote_get() blocks private
		// network addresses unless the admin opted into an internal IdP.
		$options            = (array) get_option( OpenID_Connect_Generic_Option_Settings::OPTION_NAME, array() );
		$allow_internal_idp = ! empty( $options['allow_internal_idp'] );
		$request_args       = array(
			'timeout'   => 10,
			'sslverify' => true,
		);

		$response = $allow_internal_idp
			? wp_remote_get( $discovery_url, $request_args )
			: wp_safe_remote_get( $discovery_url, $request_args );

		if ( is_wp_error( $response ) ) {
			return new WP_Error(
				'discovery-fetch-failed',
				sprintf(
					/* translators: %s: the underlying WP_Error message from the failed HTTP request. */
					__( 'Failed to fetch discovery document: %s', 'wordpress-hitobito-login' ),
					$response->get_error_message()
				)
			);
		}

		$status_code = wp_remote_retrieve_response_code( $response );

		if ( 200 !== $status_code ) {
			return new WP_Error(
				'discovery-not-found',
				sprintf(
					/* translators: %d: the HTTP status code the discovery endpoint returned. */
					__( 'OpenID discovery document not found (HTTP %d). Is this a valid Hitobito installation?', 'wordpress-hitobito-login' ),
					$status_code
				)
			);
		}

		$body = wp_remote_retrieve_body( $response );

		if ( empty( $body ) ) {
			return new WP_Error(
				'empty-discovery',
				__( 'Discovery document is empty.', 'wordpress-hitobito-login' )
			);
		}

		$config = json_decode( $body, true );

		if ( ! is_array( $config ) ) {
			return new WP_Error(
				'invalid-json',
				__( 'Discovery document is not valid JSON.', 'wordpress-hitobito-login' )
			);
		}

		// Extract required endpoints.
		$required_keys = array(
			'authorization_endpoint',
			'token_endpoint',
			'userinfo_endpoint',
		);

		foreach ( $required_keys as $key ) {
			if ( empty( $config[ $key ] ) ) {
				return new WP_Error(
					'missing-endpoint',
					sprintf(
						/* translators: %s: the missing OpenID discovery field name, e.g. "token_endpoint". */
						__( 'Discovery document missing required endpoint: %s', 'wordpress-hitobito-login' ),
						$key
					)
				);
			}
		}

		// Return normalized endpoint mapping.
		return array(
			'endpoint_login'      => $config['authorization_endpoint'],
			'endpoint_token'      => $config['token_endpoint'],
			'endpoint_userinfo'   => $config['userinfo_endpoint'],
			'endpoint_end_session' => $config['end_session_endpoint'] ?? '',
			'endpoint_jwks'       => $config['jwks_uri'] ?? '',
			'issuer'              => $config['issuer'] ?? '',
		);
	}

	/**
	 * Normalize a URL by ensuring it has a scheme and ends with a slash.
	 *
	 * @param string $url The URL to normalize.
	 *
	 * @return string|false Normalized URL or false if invalid.
	 */
	private static function normalize_url( $url ) {
		if ( empty( $url ) ) {
			return false;
		}

		// Ensure scheme.
		if ( ! preg_match( '#^https?://#i', $url ) ) {
			$url = 'https://' . $url;
		}

		// Ensure trailing slash.
		if ( '/' !== substr( $url, -1 ) ) {
			$url .= '/';
		}

		// Validate URL.
		if ( ! filter_var( $url, FILTER_VALIDATE_URL ) ) {
			return false;
		}

		return $url;
	}
}

// Register on admin pages.
if ( is_admin() ) {
	Hitobito_OpenID_Discovery::register();
}


