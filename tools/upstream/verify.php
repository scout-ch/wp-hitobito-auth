<?php
/**
 * Post-merge smoke test for the Hitobito fork.
 *
 * `doctor` compares text, and text was green while the site was fatally
 * broken three separate ways after the 3.11.3 merge. Every one of them was an
 * upstream API change that only PHP itself can see:
 *
 *   - a method declared twice (php -l catches this one)
 *   - an override missing a `: void` return type upstream had added
 *   - a call to an upstream method that had grown an argument
 *   - a runtime Composer dependency whose autoloader was never required
 *
 * This script loads the real class hierarchy so PHP performs its own
 * declaration-compatibility checks, with WordPress stubbed out. No database,
 * no WordPress install, no dev dependencies needed.
 *
 * Run via: bash tools/upstream/upstream.sh verify
 */

// The plugin files bail unless they think they are inside WordPress.
define( 'ABSPATH', __DIR__ . '/' );

$root = dirname( __DIR__, 2 );
$fail = array();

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

// ── 0. The version must be stated identically in all three places ───────────
// These drifted before: readme.txt still claimed upstream's 3.10.0 while the
// plugin was 1.0.0. WordPress reads the header, the updater reads the readme,
// and the class constant drives the upgrade routine — a mismatch means one of
// them is lying to somebody.
$plugin_src = file_get_contents( $root . '/openid-connect-generic.php' );
$readme_src = file_get_contents( $root . '/readme.txt' );

preg_match( '/^ \* Version:\s+(\S+)/m', $plugin_src, $m_header );
preg_match( "/const VERSION\s*=\s*'([^']+)'/", $plugin_src, $m_const );
preg_match( '/^Stable tag:\s*(\S+)/m', $readme_src, $m_readme );

$versions = array(
	'plugin header'      => isset( $m_header[1] ) ? $m_header[1] : '?',
	'VERSION constant'   => isset( $m_const[1] ) ? $m_const[1] : '?',
	'readme Stable tag'  => isset( $m_readme[1] ) ? $m_readme[1] : '?',
);

if ( count( array_unique( $versions ) ) !== 1 ) {
	$parts = array();
	foreach ( $versions as $where => $v ) {
		$parts[] = "$where=$v";
	}
	$fail[] = 'version disagrees between sources: ' . implode( ', ', $parts );
}

// ── 1. Composer runtime dependencies must actually be autoloaded ────────────
$composer = json_decode( file_get_contents( $root . '/composer.json' ), true );
$runtime  = array_diff_key(
	isset( $composer['require'] ) ? $composer['require'] : array(),
	array_flip( array( 'php', 'composer/installers' ) )
);

if ( ! empty( $runtime ) ) {
	$loads_autoloader = false;
	foreach ( array_merge( array( $root . '/openid-connect-generic.php' ), glob( $root . '/includes/*.php' ) ) as $f ) {
		if ( strpos( file_get_contents( $f ), 'vendor/autoload.php' ) !== false ) {
			$loads_autoloader = true;
			break;
		}
	}
	if ( ! $loads_autoloader ) {
		$fail[] = 'composer.json declares runtime dependencies (' . implode( ', ', array_keys( $runtime ) )
			. ') but nothing requires vendor/autoload.php';
	}

	// And the packages must be present and registered, not merely on disk.
	if ( ! file_exists( $root . '/vendor/autoload.php' ) ) {
		$fail[] = 'vendor/autoload.php is missing - run: composer install --no-dev';
	} else {
		require_once $root . '/vendor/autoload.php';
		foreach ( array_keys( $runtime ) as $pkg ) {
			// firebase/php-jwt -> Firebase\JWT\JWT is the one that matters today.
			if ( 'firebase/php-jwt' === $pkg && ! class_exists( 'Firebase\JWT\JWT' ) ) {
				$fail[] = 'firebase/php-jwt is required but Firebase\JWT\JWT does not autoload'
					. ' - vendor/ is stale, run: rm -rf vendor && composer install --no-dev';
			}
		}
	}
}

// Stop here if the dependency situation is already broken: loading classes
// without the autoloader produces a confusing unrelated fatal that hides the
// real diagnosis above.
if ( ! empty( $fail ) ) {
	foreach ( $fail as $f ) {
		echo "verify: FAIL  $f\n";
	}
	exit( 1 );
}

// ── 2. Load the class hierarchy so PHP checks declarations ──────────────────
// Parents before children, or the subclass cannot be declared at all. The root
// plugin file comes first: it defines OpenID_Connect_Generic, the base class
// every Hitobito_* subclass extends.
$order = array_merge(
	array( $root . '/openid-connect-generic.php' ),
	glob( $root . '/includes/openid-connect-generic-*.php' ),
	array( $root . '/includes/functions.php' ),
	glob( $root . '/includes/hitobito-*.php' )
);

foreach ( $order as $file ) {
	if ( ! file_exists( $file ) ) {
		continue;
	}
	require_once $file;
}

// ── 3. Every Hitobito override must match its parent's signature ────────────
// PHP already enforces this on load for non-constructors; doing it explicitly
// gives a readable report instead of a bare fatal, and covers constructors,
// which PHP exempts but which still break callers.
foreach ( get_declared_classes() as $class ) {
	if ( strpos( $class, 'Hitobito_' ) !== 0 ) {
		continue;
	}
	$rc     = new ReflectionClass( $class );
	$parent = $rc->getParentClass();
	if ( ! $parent ) {
		continue;
	}

	foreach ( $rc->getMethods() as $m ) {
		if ( $m->getDeclaringClass()->getName() !== $class || ! $parent->hasMethod( $m->getName() ) ) {
			continue;
		}
		$pm = $parent->getMethod( $m->getName() );

		// Constructors are exempt from PHP's LSP check by design; the fork
		// changes them deliberately. Report only argument-count regressions
		// that would break an inherited caller.
		if ( '__construct' === $m->getName() ) {
			if ( $m->getNumberOfRequiredParameters() > $pm->getNumberOfParameters() ) {
				$fail[] = "$class::__construct requires more arguments than "
					. $parent->getName() . '::__construct accepts';
			}
			continue;
		}

		$mr = $m->hasReturnType() ? (string) $m->getReturnType() : '';
		$pr = $pm->hasReturnType() ? (string) $pm->getReturnType() : '';
		if ( $mr !== $pr ) {
			$fail[] = "$class::{$m->getName()}() returns '" . ( $mr ?: 'none' ) . "' but "
				. $parent->getName() . '::' . $m->getName() . "() returns '" . ( $pr ?: 'none' ) . "'";
		}
		if ( $m->getNumberOfParameters() !== $pm->getNumberOfParameters() ) {
			$fail[] = "$class::{$m->getName()}() takes " . $m->getNumberOfParameters()
				. ' parameters but the parent takes ' . $pm->getNumberOfParameters();
		}
	}
}

// ── report ──────────────────────────────────────────────────────────────────
if ( empty( $fail ) ) {
	echo "verify: OK\n";
	exit( 0 );
}
foreach ( $fail as $f ) {
	echo "verify: FAIL  $f\n";
}
exit( 1 );
