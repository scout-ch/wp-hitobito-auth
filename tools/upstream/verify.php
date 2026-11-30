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
// Upstream's bootstrap() runs at include time and reads its settings.
if ( ! function_exists( 'get_option' ) ) {
	function get_option( $name, $default = false ) {
		return $default; }
}
if ( ! function_exists( 'apply_filters' ) ) {
	function apply_filters( $hook, $value ) {
		return $value; }
}

// ── Coexistence mode: run by `upstream.sh verify` as its own PHP process ────
// Loads a pristine upstream release first - WordPress sorts it before this
// plugin's folder - then every class and function of this fork, the way a
// site running both plugins does. A shared class or function name is a PHP
// fatal here, exactly as it would be on that site.
if ( isset( $argv[1] ) && '--coexist' === $argv[1] ) {
	// Absolute before the chdir() below makes a relative path mean something else.
	$pristine = isset( $argv[2] ) ? (string) realpath( $argv[2] ) : '';
	if ( '' === $pristine || ! is_file( $pristine . '/openid-connect-generic.php' ) ) {
		echo "verify: FAIL  --coexist needs the path of a pristine upstream checkout\n";
		exit( 1 );
	}

	// Both main files end in `require_once 'includes/functions.php'`, which PHP
	// resolves against the working directory before the file's own directory.
	// WordPress never runs from a plugin directory, so neither may this.
	chdir( sys_get_temp_dir() );

	// Upstream registers its (stand-in) autoloader from its own bootstrap. This
	// fork registers its autoloaders on plugins_loaded, which never fires here,
	// so that is done by hand - it also exercises the AuthFlowSync_Oidc_* mapping.
	require_once $pristine . '/openid-connect-generic.php';
	require_once $root . '/openid-connect-generic.php';
	require_once $root . '/vendor/autoload.php';
	spl_autoload_register( array( 'AuthFlowSync_Plugin', 'authflowsync_autoload' ) );

	// Then every file, so nothing escapes because no code path reached it yet.
	foreach ( array( $pristine, $root ) as $dir ) {
		foreach ( glob( $dir . '/includes/*.php' ) as $f ) {
			require_once $f;
		}
	}

	// Fatals ended the process above. What is left are names both plugins use
	// without PHP noticing: hooks, options, meta keys, shortcodes, AJAX actions.
	// Collect every string literal upstream uses under its own prefixes...
	$is_upstream_name = function ( $s ) {
		return (bool) preg_match( '/openid[-_]connect|^OIDC_|^oidcg_|^OpenID_Connect_Generic/', $s );
	};
	$literals = function ( $file ) {
		$out = array();
		foreach ( token_get_all( file_get_contents( $file ) ) as $t ) {
			if ( is_array( $t ) && T_CONSTANT_ENCAPSED_STRING === $t[0] ) {
				$out[] = array( substr( $t[1], 1, -1 ), $t[2] );
			}
		}
		return $out;
	};
	$upstream_names = array();
	foreach ( array_merge( array( $pristine . '/openid-connect-generic.php' ), glob( $pristine . '/includes/*.php' ) ) as $f ) {
		foreach ( $literals( $f ) as $lit ) {
			if ( $is_upstream_name( $lit[0] ) ) {
				$upstream_names[ $lit[0] ] = true;
			}
		}
	}

	// ...and fail on any of them in this fork's shipped code. A deliberate use
	// of an old name goes in here as 'includes/file.php' => array( 'name' ),
	// or '*' for the whole file, with a comment saying why.
	$allowed = array();
	$shared  = array();
	foreach ( array_merge( array( $root . '/openid-connect-generic.php' ), glob( $root . '/includes/*.php' ) ) as $f ) {
		$rel = substr( $f, strlen( $root ) + 1 );
		foreach ( $literals( $f ) as $lit ) {
			if ( ! isset( $upstream_names[ $lit[0] ] ) ) {
				continue;
			}
			if ( isset( $allowed[ $rel ] ) && ( '*' === $allowed[ $rel ] || in_array( $lit[0], $allowed[ $rel ], true ) ) ) {
				continue;
			}
			$shared[] = "$rel:{$lit[1]} uses upstream's '{$lit[0]}'";
		}
	}

	if ( empty( $shared ) ) {
		echo 'verify: OK  loaded next to pristine upstream, no shared class, function or name ('
			. count( $upstream_names ) . " upstream names checked)\n";
		exit( 0 );
	}
	foreach ( $shared as $s ) {
		echo "verify: FAIL  $s\n";
	}
	exit( 1 );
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

// Composer names its autoloader class ComposerAutoloaderInit<suffix>, and this
// fork's vendor/ started out as upstream's - same suffix, so a site running
// both plugins fataled on that class even with every plugin class renamed.
$suffix = isset( $composer['config']['autoloader-suffix'] ) ? $composer['config']['autoloader-suffix'] : '';
if ( '' === $suffix ) {
	$fail[] = 'composer.json has no config.autoloader-suffix - the autoloader class could collide with upstream\'s';
} elseif ( file_exists( $root . '/vendor/autoload.php' )
	&& false === strpos( file_get_contents( $root . '/vendor/autoload.php' ), 'ComposerAutoloaderInit' . $suffix . '::' ) ) {
	$fail[] = "vendor/autoload.php does not use autoloader-suffix '$suffix' - run: composer dump-autoload --no-dev --optimize";
}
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
	} elseif ( empty( $fail ) ) { // A stale autoloader fatals on require, hiding the reason found above.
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

// ── 2a. The fork's own classes must autoload ────────────────────────────────
// They are not in Composer's classmap: AuthFlowSync_Plugin::authflowsync_autoload()
// is the only thing that loads them on a real site. Step 2 requires every file
// by hand, which would hide a broken class-to-filename mapping - after the
// rename to AuthFlowSync_ that mapping silently matched nothing. So resolve
// each class named after its file through the autoloader first.
require_once $root . '/openid-connect-generic.php';
spl_autoload_register( array( 'AuthFlowSync_Plugin', 'authflowsync_autoload' ) );
foreach ( glob( $root . '/includes/hitobito-*.php' ) as $f ) {
	preg_match_all( '/^\s*(?:abstract\s+|final\s+)?class\s+(AuthFlowSync_\w+)/m', file_get_contents( $f ), $m );
	foreach ( $m[1] as $class ) {
		$expected = 'hitobito-' . strtolower( str_replace( '_', '-', substr( $class, strlen( 'AuthFlowSync_' ) ) ) ) . '.php';
		if ( basename( $f ) === $expected && ! class_exists( $class ) ) {
			$fail[] = "$class does not autoload from includes/$expected - check AuthFlowSync_Plugin::authflowsync_autoload()";
		}
	}
}

// ── 2. Load the class hierarchy so PHP checks declarations ──────────────────
// Parents before children, or the subclass cannot be declared at all. The root
// plugin file comes first: it defines AuthFlowSync_Oidc, the base class every
// AuthFlowSync_* subclass extends.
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
	if ( strpos( $class, 'AuthFlowSync_' ) !== 0 ) {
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
