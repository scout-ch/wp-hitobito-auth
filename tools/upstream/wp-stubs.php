<?php
/**
 * WordPress stand-ins for loading the plugin's PHP outside WordPress.
 *
 * Shared by verify.php and extensions.php. Only functions reached at include
 * time are needed; anything called from inside a method body never runs.
 *
 * @package AuthFlow Sync for Hitobito
 */

// The plugin files bail unless they think they are inside WordPress.
define( 'ABSPATH', __DIR__ . '/' );

// ── WordPress stubs ─────────────────────────────────────────────────────────
// Only functions reached at include time are needed. Anything called from
// inside a method body never runs here.
$void_stubs = array(
	'add_action',
	'add_filter',
	'register_activation_hook',
	'register_deactivation_hook',
	'add_shortcode',
	'wp_enqueue_script',
	'wp_enqueue_style',
	'wp_localize_script',
	'do_action',
);
foreach ( $void_stubs as $fn ) {
	if ( ! function_exists( $fn ) ) {
		eval( "function $fn() {}" );
	}
}

// Returning false keeps include-time guards such as `if ( is_admin() )` from
// executing their bodies, which is what we want: we are loading declarations,
// not booting WordPress.
$false_stubs = array( 'is_admin', 'wp_doing_ajax', 'is_user_logged_in', 'wp_doing_cron' );
foreach ( $false_stubs as $fn ) {
	if ( ! function_exists( $fn ) ) {
		eval( "function $fn() { return false; }" );
	}
}

$string_stubs = array( 'admin_url', 'site_url', 'plugins_url', 'wp_create_nonce', 'plugin_dir_path', 'plugin_dir_url' );
foreach ( $string_stubs as $fn ) {
	if ( ! function_exists( $fn ) ) {
		eval( "function $fn() { return ''; }" );
	}
}
if ( ! function_exists( '__' ) ) {
	function __( $text, $domain = null ) {
		return $text; }
}
if ( ! function_exists( 'esc_html__' ) ) {
	function esc_html__( $text, $domain = null ) {
		return $text; }
}
// Upstream's bootstrap() runs at include time and reads its settings.
if ( ! function_exists( 'get_option' ) ) {
	function get_option( $name, $default = false ) {
		return $default; }
}
if ( ! function_exists( 'apply_filters' ) ) {
	function apply_filters( $hook, $value ) {
		return $value; }
}
