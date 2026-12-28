<?php
/**
 * PHPUnit bootstrap.
 *
 * Wires the wp-phpunit/wp-phpunit composer package (installed via a full
 * `composer install`, not the --no-dev used for the normal dev/release
 * setup) to this repo's own tests/phpunit/wp-tests-config.php, then loads
 * the plugin the same way WordPress would load a real mu-plugin - before
 * `muplugins_loaded`, so its own `plugins_loaded` hook still fires normally
 * afterward.
 *
 * @package AuthFlow Sync for Hitobito
 */

if ( false === getenv( 'WP_PHPUNIT__DIR' ) ) {
	fwrite( STDERR, "wp-phpunit/wp-phpunit is not installed - run \`composer install\` (without --no-dev).\n" );
	exit( 1 );
}

// The full file path, not a directory - wp-phpunit's bootstrap only
// appends '/wp-tests-config.php' itself in its fallback (undefined) branch.
define( 'WP_TESTS_CONFIG_FILE_PATH', __DIR__ . '/phpunit/wp-tests-config.php' );

require getenv( 'WP_PHPUNIT__DIR' ) . '/includes/functions.php';

/**
 * Load the plugin under test.
 *
 * @return void
 */
function _authflowsync_manually_load_plugin() {
	require dirname( __DIR__ ) . '/openid-connect-generic.php';
}
tests_add_filter( 'muplugins_loaded', '_authflowsync_manually_load_plugin' );

require getenv( 'WP_PHPUNIT__DIR' ) . '/includes/bootstrap.php';

// ← upstream (3.13): test helpers, which extend the plugin's classes.
require __DIR__ . '/phpunit/helpers/settings-with-constants.php';
