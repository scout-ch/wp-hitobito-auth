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

// Define Plugin Globals.
defined( 'AUTHFLOWSYNC_CLIENT_ID' ) || define( 'AUTHFLOWSYNC_CLIENT_ID', bin2hex( random_bytes( 32 ) ) );
defined( 'AUTHFLOWSYNC_CLIENT_SECRET' ) || define( 'AUTHFLOWSYNC_CLIENT_SECRET', bin2hex( random_bytes( 16 ) ) );
defined( 'AUTHFLOWSYNC_ENDPOINT_LOGIN_URL' ) || define( 'AUTHFLOWSYNC_ENDPOINT_LOGIN_URL', 'https://oidc/oauth2/authorize' );
defined( 'AUTHFLOWSYNC_ENDPOINT_USERINFO_URL' ) || define( 'AUTHFLOWSYNC_ENDPOINT_USERINFO_URL', 'https://oidc/oauth2/userinfo' );
defined( 'AUTHFLOWSYNC_ENDPOINT_TOKEN_URL' ) || define( 'AUTHFLOWSYNC_ENDPOINT_TOKEN_URL', 'https://oidc/oauth2/token' );
defined( 'AUTHFLOWSYNC_ENDPOINT_LOGOUT_URL' ) || define( 'AUTHFLOWSYNC_ENDPOINT_LOGOUT_URL', 'https://oidc/oauth2/logout' );
defined( 'AUTHFLOWSYNC_CLIENT_SCOPE' ) || define( 'AUTHFLOWSYNC_CLIENT_SCOPE', 'email profile openid' );
defined( 'AUTHFLOWSYNC_LOGIN_TYPE' ) || define( 'AUTHFLOWSYNC_LOGIN_TYPE', 'button' );
defined( 'AUTHFLOWSYNC_LINK_EXISTING_USERS' ) || define( 'AUTHFLOWSYNC_LINK_EXISTING_USERS', 0 );
defined( 'AUTHFLOWSYNC_ENFORCE_PRIVACY' ) || define( 'AUTHFLOWSYNC_ENFORCE_PRIVACY', 0 );
defined( 'AUTHFLOWSYNC_CREATE_IF_DOES_NOT_EXIST' ) || define( 'AUTHFLOWSYNC_CREATE_IF_DOES_NOT_EXIST', 1 );
defined( 'AUTHFLOWSYNC_REDIRECT_USER_BACK' ) || define( 'AUTHFLOWSYNC_REDIRECT_USER_BACK', 0 );
defined( 'AUTHFLOWSYNC_REDIRECT_ON_LOGOUT' ) || define( 'AUTHFLOWSYNC_REDIRECT_ON_LOGOUT', 1 );
defined( 'AUTHFLOWSYNC_ACR_VALUES' ) || define( 'AUTHFLOWSYNC_ACR_VALUES', '' );
defined( 'AUTHFLOWSYNC_ENABLE_LOGGING' ) || define( 'AUTHFLOWSYNC_ENABLE_LOGGING', 0 );
defined( 'AUTHFLOWSYNC_LOG_LIMIT' ) || define( 'AUTHFLOWSYNC_LOG_LIMIT', 1000 );
