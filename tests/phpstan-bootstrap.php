<?php
/**
 * Phpstan bootstrap file.
 *
 * @package   AuthFlowSync_Oidc
 * @author    Jonathan Daggerhart <jonathan@daggerhart.com>
 * @author    Tim Nolte <tim.nolte@ndigitals.com>
 * @copyright 2015-2020 daggerhart
 * @license   http://www.gnu.org/licenses/gpl-2.0.txt GPL-2.0+
 * @link      https://github.com/daggerhart
 */

// Define whether running under WP-CLI.
defined( 'WP_CLI' ) || define( 'WP_CLI', false );

// Define WordPress language directory.
defined( 'WP_LANG_DIR' ) || define( 'WP_LANG_DIR', 'wordpress/src/wp-includes/languages/' );

defined( 'COOKIE_DOMAIN' ) || define( 'COOKIE_DOMAIN', 'localhost' );
defined( 'COOKIEPATH' ) || define( 'COOKIEPATH', '/');

// WooCommerce functions used when WooCommerce is active.
if ( ! function_exists( 'is_wc_endpoint_url' ) ) {
	/**
	 * Whether the current page is a WooCommerce endpoint.
	 *
	 * @param string|false $endpoint The endpoint to check, or false for any endpoint.
	 *
	 * @return bool
	 */
	function is_wc_endpoint_url( $endpoint = false ) {
		return false;
	}
}

if ( ! function_exists( 'wc_get_page_permalink' ) ) {
	/**
	 * The permalink of a WooCommerce page.
	 *
	 * @param string      $page     The page slug, for example 'myaccount'.
	 * @param string|null $fallback The URL to use if the page isn't set.
	 *
	 * @return string
	 */
	function wc_get_page_permalink( $page, $fallback = null ) {
		return '';
	}
}

if ( ! function_exists( 'wc_get_checkout_url' ) ) {
	/**
	 * The URL of the WooCommerce checkout page.
	 *
	 * @return string
	 */
	function wc_get_checkout_url() {
		return '';
	}
}

// ← fork: upstream's release builds ship php-jwt under the plugin's namespace
// (vendor-prefixed/). This fork ships vendor/firebase, and bootstrap() aliases
// it under those names at runtime; this tells PHPStan the same.
foreach ( array( 'JWT', 'JWK', 'Key' ) as $authflowsync_jwt_class ) {
	if ( ! class_exists( 'AuthFlowSyncOidc\\Vendor\\Firebase\\JWT\\' . $authflowsync_jwt_class ) ) {
		class_alias( 'Firebase\\JWT\\' . $authflowsync_jwt_class, 'AuthFlowSyncOidc\\Vendor\\Firebase\\JWT\\' . $authflowsync_jwt_class );
	}
}
