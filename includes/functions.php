<?php
/**
 * Global OIDCG functions.
 *
 * @package   AuthFlowSync_Oidc
 * @author    Jonathan Daggerhart <jonathan@daggerhart.com>
 * @copyright 2015-2020 Jonathan Daggerhart; modified 2025 by Pfadi Laupen (Hitobito fork)
 * @license   http://www.gnu.org/licenses/gpl-2.0.txt GPL-2.0+
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Return a single use authentication URL.
 *
 * @return string
 */
function authflowsync_get_authentication_url() {
	return \AuthFlowSync_Oidc::instance()->client_wrapper->get_authentication_url();
}

/**
 * Refresh a user claim and update the user metadata.
 *
 * @param WP_User $user             The user object.
 * @param array   $token_response   The token response.
 *
 * @return WP_Error|array
 */
function authflowsync_refresh_user_claim( $user, $token_response ) {
	return \AuthFlowSync_Oidc::instance()->client_wrapper->refresh_user_claim( $user, $token_response );
}
