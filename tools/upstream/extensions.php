<?php
/**
 * What the Hitobito layer needs from OpenID Connect Generic, checked against a
 * pristine upstream release. No database, no WordPress, no network, no dev
 * dependencies: the same release always gives the same answer.
 *
 *   php extensions.php fork <dir>     <dir>: an upstream release with this
 *                                     fork's names applied (upstream.sh does it)
 *   php extensions.php surface <dir>  <dir>: an upstream release as published
 *
 * fork: loads upstream's classes from <dir>, not this fork's bundled copy, and
 * the Hitobito layer (includes/hitobito-*.php) on top. PHP itself refuses an
 * override whose signature no longer fits. Then:
 *
 *   - every method that overrides an upstream one is marked #[\Override], and
 *     every method marked #[\Override] still overrides a non-private upstream
 *     method. Without the mark, a renamed upstream method turns an override
 *     into dead code without any error. Constructors are exempt: PHP doesn't
 *     allow the attribute on them. (PHP 8.3+ checks the mark itself, too.)
 *   - every upstream member the layer uses ($this->…, parent::…, self::…,
 *     AuthFlowSync_Oidc_…::…, new AuthFlowSync_Oidc_…) still exists, is
 *     visible from there, and takes the number of arguments passed.
 *   - upstream methods instantiate and call the class they were called on
 *     (`new static`, `static::`), where a Hitobito subclass replaces them.
 *   - every upstream hook the layer hooks into is still fired, with at least
 *     the number of arguments the callback accepts.
 *
 * It also lists the fork-only dependencies: overrides and protected members.
 * A plugin built on top of an unmodified upstream install can't use them; as
 * long as there are any, the Hitobito layer needs the bundled upstream copy.
 *
 * surface: prints upstream's public extension points, one per line, sorted:
 * hooks with their argument counts, global functions, constants, shortcodes,
 * and hooks that hand out a service container or provider. upstream.sh
 * compares this with tools/upstream/extension-surface.txt.
 *
 * Run via: bash tools/upstream/upstream.sh extensions [version]
 *          bash tools/upstream/upstream.sh surface [version] [--record]
 *
 * @package AuthFlow Sync for Hitobito
 */

// phpcs:disable WordPress.WP.AlternativeFunctions,WordPress.Security.EscapeOutput -- a CLI tool, not plugin code.

$mode = isset( $argv[1] ) ? (string) $argv[1] : '';
$dir  = isset( $argv[2] ) ? (string) realpath( $argv[2] ) : '';
if ( ! in_array( $mode, array( 'fork', 'surface' ), true ) || '' === $dir || ! is_file( $dir . '/openid-connect-generic.php' ) ) {
	fwrite( STDERR, "usage: php extensions.php fork|surface <upstream release folder>\n" );
	exit( 2 );
}

$root = dirname( __DIR__, 2 );

// ── tokens ──────────────────────────────────────────────────────────────────

/**
 * Tokens of a PHP file, cached.
 *
 * @param string $file Path.
 *
 * @return array<int,mixed>
 */
function ext_tokens( $file ) {
	static $cache = array();
	if ( ! isset( $cache[ $file ] ) ) {
		$cache[ $file ] = token_get_all( (string) file_get_contents( $file ) );
	}
	return $cache[ $file ];
}

/**
 * Whether a token is whitespace or a comment.
 *
 * @param mixed $t Token.
 *
 * @return bool
 */
function ext_is_ws( $t ) {
	return is_array( $t ) && in_array( $t[0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true );
}

/**
 * Text of a token.
 *
 * @param mixed $t Token.
 *
 * @return string
 */
function ext_text( $t ) {
	return is_array( $t ) ? $t[1] : $t;
}

/**
 * Index of the next significant token after $i, or null.
 *
 * @param array<int,mixed> $t Tokens.
 * @param int              $i Index.
 *
 * @return int|null
 */
function ext_next( array $t, $i ) {
	for ( $j = $i + 1, $n = count( $t ); $j < $n; $j++ ) {
		if ( ! ext_is_ws( $t[ $j ] ) ) {
			return $j;
		}
	}
	return null;
}

/**
 * Index of the previous significant token before $i, or null.
 *
 * @param array<int,mixed> $t Tokens.
 * @param int              $i Index.
 *
 * @return int|null
 */
function ext_prev( array $t, $i ) {
	for ( $j = $i - 1; $j >= 0; $j-- ) {
		if ( ! ext_is_ws( $t[ $j ] ) ) {
			return $j;
		}
	}
	return null;
}

/**
 * Line of the token at $i.
 *
 * @param array<int,mixed> $t Tokens.
 * @param int              $i Index.
 *
 * @return int
 */
function ext_line( array $t, $i ) {
	for ( $j = $i; $j >= 0; $j-- ) {
		if ( is_array( $t[ $j ] ) ) {
			return $t[ $j ][2] + substr_count( ext_text( $t[ $j ] ), "\n", 0, 0 );
		}
	}
	return 0;
}

/**
 * The arguments of the call whose "(" is at $open.
 *
 * @param array<int,mixed> $t    Tokens.
 * @param int              $open Index of "(".
 *
 * @return array{count:int,spread:bool,close:int,first:int|null}
 */
function ext_call_args( array $t, $open ) {
	$depth      = 0;
	$commas     = 0;
	$any        = false;
	$last_comma = false;
	$spread     = false;
	$first      = null;
	for ( $i = $open, $n = count( $t ); $i < $n; $i++ ) {
		$x      = ext_text( $t[ $i ] );
		$opener = in_array( $x, array( '(', '[', '{' ), true ) || ( is_array( $t[ $i ] ) && in_array( $t[ $i ][0], array( T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES ), true ) );
		if ( $opener ) {
			++$depth;
			if ( 1 === $depth ) {
				continue;
			}
		} elseif ( in_array( $x, array( ')', ']', '}' ), true ) ) {
			--$depth;
			if ( 0 === $depth ) {
				return array(
					'count'  => $any ? ( $last_comma ? $commas : $commas + 1 ) : 0,
					'spread' => $spread,
					'close'  => $i,
					'first'  => $first,
				);
			}
		}
		if ( 1 === $depth && ! ext_is_ws( $t[ $i ] ) ) {
			if ( ',' === $x ) {
				++$commas;
				$last_comma = true;
				continue;
			}
			if ( null === $first ) {
				$first = $i;
			}
			$any        = true;
			$last_comma = false;
			if ( is_array( $t[ $i ] ) && T_ELLIPSIS === $t[ $i ][0] ) {
				$spread = true;
			}
		}
	}
	return array(
		'count'  => 0,
		'spread' => true,
		'close'  => $open,
		'first'  => null,
	);
}

/**
 * Class, trait and interface bodies in a token list: name, first and last index.
 *
 * @param array<int,mixed> $t Tokens.
 *
 * @return array<int,array{0:string,1:int,2:int}>
 */
function ext_class_ranges( array $t ) {
	$ranges  = array();
	$stack   = array();
	$depth   = 0;
	$pending = null;
	foreach ( $t as $i => $tok ) {
		if ( is_array( $tok ) && in_array( $tok[0], array( T_CLASS, T_TRAIT, T_INTERFACE ), true ) ) {
			$p = ext_prev( $t, $i );
			if ( null !== $p && is_array( $t[ $p ] ) && in_array( $t[ $p ][0], array( T_DOUBLE_COLON, T_NEW ), true ) ) {
				continue;
			}
			$j = ext_next( $t, $i );
			if ( null !== $j && is_array( $t[ $j ] ) && T_STRING === $t[ $j ][0] ) {
				$pending = $t[ $j ][1];
			}
			continue;
		}
		$x = ext_text( $tok );
		if ( '{' === $x || ( is_array( $tok ) && in_array( $tok[0], array( T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES ), true ) ) ) {
			++$depth;
			if ( null !== $pending ) {
				$stack[] = array( $pending, $i, $depth );
				$pending = null;
			}
		} elseif ( '}' === $x ) {
			if ( $stack && end( $stack )[2] === $depth ) {
				$s        = array_pop( $stack );
				$ranges[] = array( $s[0], $s[1], $i );
			}
			--$depth;
		}
	}
	return $ranges;
}

/**
 * The innermost class or trait around token $i, or ''.
 *
 * @param array<int,array{0:string,1:int,2:int}> $ranges Ranges.
 * @param int                                    $i      Index.
 *
 * @return string
 */
function ext_context( array $ranges, $i ) {
	$best = '';
	$size = PHP_INT_MAX;
	foreach ( $ranges as $r ) {
		if ( $i > $r[1] && $i < $r[2] && $r[2] - $r[1] < $size ) {
			$best = $r[0];
			$size = $r[2] - $r[1];
		}
	}
	return $best;
}

/**
 * Every hook fired in these files with a literal name: name => list of
 * array( kind, argument count or null when unknown, file, line ).
 *
 * @param string[] $files PHP files.
 *
 * @return array<string,array<int,array{0:string,1:int|null,2:string,3:int}>>
 */
function ext_fired_hooks( array $files ) {
	$fns   = array(
		'apply_filters'            => 'filter',
		'apply_filters_ref_array'  => 'filter',
		'apply_filters_deprecated' => 'filter',
		'do_action'                => 'action',
		'do_action_ref_array'      => 'action',
		'do_action_deprecated'     => 'action',
	);
	$cron  = array(
		'wp_schedule_event'        => true,
		'wp_schedule_single_event' => true,
	);
	$hooks = array();
	foreach ( $files as $file ) {
		$t = ext_tokens( $file );
		foreach ( $t as $i => $tok ) {
			if ( ! is_array( $tok ) || T_STRING !== $tok[0] || ! ( isset( $fns[ strtolower( $tok[1] ) ] ) || isset( $cron[ strtolower( $tok[1] ) ] ) ) ) {
				continue;
			}
			$p = ext_prev( $t, $i );
			if ( null !== $p && in_array( ext_text( $t[ $p ] ), array( '->', '::', 'function' ), true ) ) {
				continue;
			}
			$o = ext_next( $t, $i );
			if ( null === $o || '(' !== ext_text( $t[ $o ] ) ) {
				continue;
			}
			$args = ext_call_args( $t, $o );
			$fn   = strtolower( $tok[1] );
			if ( isset( $cron[ $fn ] ) ) {
				// WP-Cron fires the event's hook, with the arguments scheduled with it.
				for ( $j = $o + 1; $j < $args['close']; $j++ ) {
					$name = ext_literal_arg( $t, $j );
					if ( null !== $name ) {
						$hooks[ $name ][] = array( 'action', null, $file, $tok[2] );
					}
				}
				continue;
			}
			$name = ext_literal_arg( $t, $args['first'] );
			if ( null === $name ) {
				continue;
			}
			$count = ( $args['spread'] || false !== strpos( $fn, '_ref_array' ) || false !== strpos( $fn, '_deprecated' ) ) ? null : $args['count'] - 1;

			$hooks[ $name ][] = array( $fns[ $fn ], $count, $file, $tok[2] );
		}
	}
	return $hooks;
}

/**
 * The string value of a literal argument at $i that is the whole argument, or null.
 *
 * @param array<int,mixed> $t Tokens.
 * @param int|null         $i Index of the argument's first token.
 *
 * @return string|null
 */
function ext_literal_arg( array $t, $i ) {
	if ( null === $i || ! is_array( $t[ $i ] ) || T_CONSTANT_ENCAPSED_STRING !== $t[ $i ][0] ) {
		return null;
	}
	$after = ext_next( $t, $i );
	if ( null === $after || ! in_array( ext_text( $t[ $after ] ), array( ',', ')' ), true ) ) {
		return null;
	}
	return stripcslashes( substr( $t[ $i ][1], 1, -1 ) );
}

/**
 * PHP files of an upstream release that run on a site.
 *
 * @param string $dir Release folder.
 *
 * @return string[]
 */
function ext_release_files( $dir ) {
	$files = array( $dir . '/openid-connect-generic.php' );
	$files = array_merge( $files, glob( $dir . '/includes/*.php' ) ?: array() );
	foreach ( array( 'src', 'templates' ) as $sub ) {
		if ( is_dir( $dir . '/' . $sub ) ) {
			$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir . '/' . $sub, FilesystemIterator::SKIP_DOTS ) );
			foreach ( $it as $f ) {
				if ( 'php' === $f->getExtension() ) {
					$files[] = $f->getPathname();
				}
			}
		}
	}
	sort( $files );
	return $files;
}

// ── surface ─────────────────────────────────────────────────────────────────

if ( 'surface' === $mode ) {
	$lines = array();

	foreach ( ext_fired_hooks( ext_release_files( $dir ) ) as $name => $calls ) {
		$kind  = $calls[0][0];
		$count = 0;
		foreach ( $calls as $c ) {
			$count = ( null === $c[1] || null === $count ) ? null : max( $count, $c[1] );
		}
		$lines[] = sprintf( '%s %s args=%s', $kind, $name, null === $count ? '?' : $count );
	}

	// Hooks that hand out the service container or a provider: how 4.0 plans
	// to let plugins "replace or wrap its services".
	foreach ( ext_release_files( $dir ) as $file ) {
		$t = ext_tokens( $file );
		foreach ( $t as $i => $tok ) {
			if ( ! is_array( $tok ) || T_STRING !== $tok[0] || ! in_array( strtolower( $tok[1] ), array( 'apply_filters', 'do_action' ), true ) ) {
				continue;
			}
			$o = ext_next( $t, $i );
			if ( null === $o || '(' !== ext_text( $t[ $o ] ) ) {
				continue;
			}
			$args = ext_call_args( $t, $o );
			$name = ext_literal_arg( $t, $args['first'] );
			$text = '';
			for ( $j = $args['first'] ?? $o; $j < $args['close']; $j++ ) {
				$text .= ext_text( $t[ $j ] );
			}
			if ( null !== $name && preg_match( '/container|provider|service/i', $text ) ) {
				$lines[] = 'service-hook ' . $name;
			}
		}
	}

	// Global functions (includes/functions.php) and shortcodes.
	foreach ( ext_release_files( $dir ) as $file ) {
		$t      = ext_tokens( $file );
		$ranges = ext_class_ranges( $t );
		foreach ( $t as $i => $tok ) {
			if ( ! is_array( $tok ) ) {
				continue;
			}
			if ( T_FUNCTION === $tok[0] && '' === ext_context( $ranges, $i ) ) {
				$j = ext_next( $t, $i );
				if ( null !== $j && is_array( $t[ $j ] ) && T_STRING === $t[ $j ][0] ) {
					$lines[] = 'function ' . $t[ $j ][1];
				}
			}
			if ( T_STRING === $tok[0] && 'add_shortcode' === strtolower( $tok[1] ) ) {
				$o = ext_next( $t, $i );
				if ( null !== $o && '(' === ext_text( $t[ $o ] ) ) {
					$name = ext_literal_arg( $t, ext_call_args( $t, $o )['first'] );
					if ( null !== $name ) {
						$lines[] = 'shortcode ' . $name;
					}
				}
			}
			if ( T_CONSTANT_ENCAPSED_STRING === $tok[0] && preg_match( '/^[\'"](OIDC_[A-Z0-9_]+)[\'"]$/', $tok[1], $m ) ) {
				$lines[] = 'constant ' . $m[1];
			}
		}
	}

	$lines = array_values( array_unique( $lines ) );
	sort( $lines );
	echo implode( "\n", $lines ), "\n";
	exit( 0 );
}

// ── fork ────────────────────────────────────────────────────────────────────

require __DIR__ . '/wp-stubs.php';

$fail     = array();
$fork_dep = array();

// Upstream's main file ends in `require_once 'includes/functions.php'`, which
// PHP resolves against the working directory first.
chdir( sys_get_temp_dir() );

// Upstream's src/ classes from the release under test, not this fork's copy.
spl_autoload_register(
	function ( $class ) use ( $dir ) {
		$prefix = 'AuthFlowSyncOidc\\';
		if ( 0 === strncmp( $class, $prefix, strlen( $prefix ) ) ) {
			$file = $dir . '/src/' . str_replace( '\\', '/', substr( $class, strlen( $prefix ) ) ) . '.php';
			if ( is_file( $file ) ) {
				require_once $file;
			}
		}
	},
	true,
	true
);
require_once $dir . '/openid-connect-generic.php';
foreach ( glob( $dir . '/includes/*.php' ) as $f ) {
	require_once $f;
}

// The Hitobito layer. hitobito-plugin.php registers the fork's autoloader,
// which would load the bundled copy of an upstream class the release under
// test doesn't have; it is loaded last and that autoloader removed again.
spl_autoload_register(
	function ( $class ) use ( $root ) {
		if ( 0 === strncmp( $class, 'AuthFlowSync_', 13 ) && 0 !== strncmp( $class, 'AuthFlowSync_Oidc', 17 ) ) {
			$file = $root . '/includes/hitobito-' . strtolower( str_replace( '_', '-', substr( $class, 13 ) ) ) . '.php';
			if ( is_file( $file ) ) {
				require_once $file;
			}
		}
	}
);
$hitobito_files = glob( $root . '/includes/hitobito-*.php' );
usort(
	$hitobito_files,
	function ( $a, $b ) {
		return ( 'hitobito-plugin.php' === basename( $a ) ) <=> ( 'hitobito-plugin.php' === basename( $b ) ) ?: strcmp( $a, $b );
	}
);
foreach ( $hitobito_files as $f ) {
	require_once $f;
}
if ( class_exists( 'AuthFlowSync_Plugin', false ) ) {
	spl_autoload_unregister( array( 'AuthFlowSync_Plugin', 'authflowsync_autoload' ) );
}

$is_upstream = function ( ReflectionClass $c ) use ( $dir ) {
	return 0 === strpos( (string) $c->getFileName(), $dir . '/' );
};
$is_hitobito = function ( ReflectionClass $c ) use ( $root ) {
	return 0 === strpos( basename( (string) $c->getFileName() ), 'hitobito-' ) && 0 === strpos( (string) $c->getFileName(), $root . '/includes/' );
};
$rel = function ( $file ) use ( $root, $dir ) {
	return str_replace( array( $root . '/', $dir . '/' ), array( '', 'upstream:' ), (string) $file );
};

/** @var array<string,ReflectionClass> $hitobito Hitobito classes and traits by name. */
$hitobito = array();
foreach ( array_merge( get_declared_classes(), get_declared_traits() ) as $name ) {
	$c = new ReflectionClass( $name );
	if ( $is_hitobito( $c ) ) {
		$hitobito[ $name ] = $c;
	}
}

/**
 * Where a member is declared, walking up from $class: the declaring class, or null.
 *
 * @param ReflectionClass $class Class.
 * @param string          $kind  'method', 'property' or 'constant'.
 * @param string          $name  Member name.
 *
 * @return array{0:ReflectionClass,1:Reflector}|null
 */
function ext_find( ReflectionClass $class, $kind, $name ) {
	for ( $c = $class; $c; $c = $c->getParentClass() ) {
		if ( 'method' === $kind && $c->hasMethod( $name ) ) {
			$m = $c->getMethod( $name );
			if ( $m->getDeclaringClass()->getName() === $c->getName() ) {
				return array( $c, $m );
			}
		} elseif ( 'property' === $kind && $c->hasProperty( $name ) ) {
			$p = $c->getProperty( $name );
			if ( $p->getDeclaringClass()->getName() === $c->getName() ) {
				return array( $c, $p );
			}
		} elseif ( 'constant' === $kind && $c->hasConstant( $name ) ) {
			$k = $c->getReflectionConstant( $name );
			if ( $k && $k->getDeclaringClass()->getName() === $c->getName() ) {
				return array( $c, $k );
			}
		}
	}
	return null;
}

// 1. Overrides.
$overrides = 0;
foreach ( $hitobito as $name => $c ) {
	if ( $c->isTrait() || $c->isInterface() ) {
		continue;
	}
	foreach ( $c->getMethods() as $m ) {
		if ( $m->getDeclaringClass()->getName() !== $name ) {
			continue;
		}
		$marked = ! empty( $m->getAttributes( 'Override' ) );
		$parent = $c->getParentClass() ? ext_find( $c->getParentClass(), 'method', $m->getName() ) : null;
		$where  = $rel( $m->getFileName() ) . ':' . $m->getStartLine();

		if ( null === $parent ) {
			if ( $marked ) {
				$fail[] = "$where $name::{$m->getName()}() is marked #[\\Override], but no parent class has that method any more: upstream never calls it";
			}
			continue;
		}
		if ( ! $is_upstream( $parent[0] ) ) {
			continue;
		}
		$up = $parent[0]->getName() . '::' . $m->getName() . '()';
		if ( $parent[1]->isPrivate() ) {
			$fail[] = "$where overrides $up, which is private upstream: upstream calls its own method, never this one";
			continue;
		}
		// PHP doesn't allow #[\Override] on constructors; parent::__construct() calls are checked below.
		if ( ! $marked && '__construct' !== $m->getName() ) {
			$fail[] = "$where overrides $up: mark it #[\\Override], so a rename upstream fails here instead of silently disabling it";
			continue;
		}
		++$overrides;
		$fork_dep[ "override $up" ] = $where;
	}
}

// 2. Upstream members used by the layer, and the arguments passed to them.
$members = array();
$checked_calls = 0;

$check_member = function ( ReflectionClass $target, $kind, $name, $from, $where, $call_args = null, $is_parent = false ) use ( &$fail, &$fork_dep, &$members, &$checked_calls, $is_upstream, $is_hitobito ) {
	if ( 'property' === $kind && $target->hasMethod( '__get' ) && null === ext_find( $target, 'property', $name ) ) {
		return;
	}
	$found = ext_find( $is_parent ? $target->getParentClass() : $target, $kind, $name );
	if ( null === $found ) {
		if ( ! $is_parent && $is_hitobito( $target ) ) {
			// Not ours and not upstream's: phpstan reports undefined members.
			return;
		}
		$fail[] = "$where uses {$target->getName()}::$name ($kind), which upstream doesn't have any more";
		return;
	}
	list( $declaring, $member ) = $found;
	if ( ! $is_upstream( $declaring ) ) {
		return;
	}
	$label = $declaring->getName() . '::' . $name . ( 'method' === $kind ? '()' : '' );
	if ( $member->isPrivate() ) {
		$fail[] = "$where uses $label, which is private upstream";
		return;
	}
	if ( $member->isProtected() ) {
		if ( null === $from || ! ( $from->getName() === $declaring->getName() || $from->isSubclassOf( $declaring->getName() ) ) ) {
			$fail[] = "$where uses $label, which is protected upstream";
			return;
		}
		$fork_dep[ "protected $label" ] = $where;
	}
	$members[ $label ] = true;

	if ( 'method' === $kind && null !== $call_args && ! $call_args['spread'] ) {
		++$checked_calls;
		$n   = $call_args['count'];
		$min = $member->getNumberOfRequiredParameters();
		$max = $member->isVariadic() ? PHP_INT_MAX : $member->getNumberOfParameters();
		if ( $n < $min || $n > $max ) {
			$fail[] = sprintf( '%s passes %d argument(s) to %s, which takes %s', $where, $n, $label, $min === $max ? $min : $min . ( PHP_INT_MAX === $max ? ' or more' : '-' . $max ) );
		}
	}
};

$listened = array();
foreach ( $hitobito_files as $file ) {
	$t      = ext_tokens( $file );
	$ranges = ext_class_ranges( $t );
	foreach ( $t as $i => $tok ) {
		if ( ! is_array( $tok ) ) {
			continue;
		}
		$where = $rel( $file ) . ':' . $tok[2];
		$ctx   = ext_context( $ranges, $i );

		// Contexts: the class itself, or every Hitobito class using the trait.
		$contexts = array();
		if ( isset( $hitobito[ $ctx ] ) ) {
			if ( $hitobito[ $ctx ]->isTrait() ) {
				foreach ( $hitobito as $c ) {
					if ( ! $c->isTrait() && in_array( $ctx, $c->getTraitNames(), true ) ) {
						$contexts[] = $c;
					}
				}
			} else {
				$contexts[] = $hitobito[ $ctx ];
			}
		}

		// add_filter( 'authflowsync…', $callback, $priority, $accepted_args ).
		if ( T_STRING === $tok[0] && in_array( strtolower( $tok[1] ), array( 'add_filter', 'add_action' ), true ) ) {
			$o = ext_next( $t, $i );
			if ( null === $o || '(' !== ext_text( $t[ $o ] ) ) {
				continue;
			}
			$args = ext_call_args( $t, $o );
			$name = ext_literal_arg( $t, $args['first'] );
			if ( null === $name || 0 !== strpos( $name, 'authflowsync' ) ) {
				continue;
			}
			// The fourth argument, when it is a literal number.
			$accepted = 1;
			if ( $args['count'] >= 4 ) {
				$depth = 0;
				$nth   = 0;
				for ( $j = $o; $j < $args['close']; $j++ ) {
					$x = ext_text( $t[ $j ] );
					if ( in_array( $x, array( '(', '[', '{' ), true ) ) {
						++$depth;
					} elseif ( in_array( $x, array( ')', ']', '}' ), true ) ) {
						--$depth;
					} elseif ( 1 === $depth && ',' === $x ) {
						++$nth;
						if ( 3 === $nth ) {
							$k = ext_next( $t, $j );
							if ( null !== $k && is_array( $t[ $k ] ) && T_LNUMBER === $t[ $k ][0] ) {
								$accepted = (int) $t[ $k ][1];
							}
						}
					}
				}
			}
			$listened[ $name ][] = array( $accepted, $where, strtolower( $tok[1] ) );
			continue;
		}

		// $this->name and $this->name( … ).
		if ( T_VARIABLE === $tok[0] && '$this' === $tok[1] ) {
			$a = ext_next( $t, $i );
			$b = null !== $a ? ext_next( $t, $a ) : null;
			if ( null === $b || ! in_array( ext_text( $t[ $a ] ), array( '->', '?->' ), true ) || ! is_array( $t[ $b ] ) || T_STRING !== $t[ $b ][0] ) {
				continue;
			}
			$o    = ext_next( $t, $b );
			$call = null !== $o && '(' === ext_text( $t[ $o ] );
			foreach ( $contexts as $c ) {
				$check_member( $c, $call ? 'method' : 'property', $t[ $b ][1], $c, $where, $call ? ext_call_args( $t, $o ) : null );
			}
			continue;
		}

		// parent::, self::, static::, AuthFlowSync_Oidc…:: and new AuthFlowSync_Oidc….
		if ( in_array( $tok[0], array( T_STRING, T_STATIC ), true ) ) {
			$a = ext_next( $t, $i );
			if ( null === $a ) {
				continue;
			}
			$p        = ext_prev( $t, $i );
			$is_new   = null !== $p && is_array( $t[ $p ] ) && T_NEW === $t[ $p ][0];
			$word     = $tok[1];
			$upstream = 0 === strncmp( $word, 'AuthFlowSync_Oidc', 17 ) && class_exists( $word, false );

			if ( $is_new && 0 === strncmp( $word, 'AuthFlowSync_Oidc', 17 ) ) {
				if ( ! class_exists( $word, false ) ) {
					$fail[] = "$where instantiates $word, which upstream doesn't have any more";
					continue;
				}
				$target = new ReflectionClass( $word );
				$ctor   = $target->getConstructor();
				if ( $ctor && '(' === ext_text( $t[ $a ] ) ) {
					$check_member( $target, 'method', $ctor->getName(), $contexts[0] ?? null, $where, ext_call_args( $t, $a ) );
				}
				continue;
			}
			if ( T_DOUBLE_COLON !== ( is_array( $t[ $a ] ) ? $t[ $a ][0] : null ) ) {
				if ( 0 === strncmp( $word, 'AuthFlowSync_Oidc', 17 ) && ! $upstream && ! $is_new && preg_match( '/^AuthFlowSync_Oidc(_[A-Za-z_]+)?$/', $word ) && null !== $p && in_array( ext_text( $t[ $p ] ), array( 'extends', 'instanceof' ), true ) ) {
					$fail[] = "$where uses $word, which upstream doesn't have any more";
				}
				continue;
			}
			$b = ext_next( $t, $a );
			if ( null === $b || ! is_array( $t[ $b ] ) || in_array( $t[ $b ][0], array( T_CLASS ), true ) ) {
				continue;
			}
			$member = ltrim( $t[ $b ][1], '$' );
			$o      = ext_next( $t, $b );
			$call   = null !== $o && '(' === ext_text( $t[ $o ] );
			$kind   = $call ? 'method' : ( T_VARIABLE === $t[ $b ][0] ? 'property' : 'constant' );
			$args   = $call ? ext_call_args( $t, $o ) : null;

			$lower = strtolower( $word );
			if ( 'parent' === $lower ) {
				foreach ( $contexts as $c ) {
					if ( $c->getParentClass() ) {
						$check_member( $c, $kind, $member, $c, $where, $args, true );
					}
				}
			} elseif ( in_array( $lower, array( 'self', 'static' ), true ) ) {
				foreach ( $contexts as $c ) {
					$check_member( $c, $kind, $member, $c, $where, $args );
				}
			} elseif ( 0 === strncmp( $word, 'AuthFlowSync_Oidc', 17 ) ) {
				if ( ! $upstream ) {
					$fail[] = "$where uses $word::$member, but upstream doesn't have the class $word any more";
					continue;
				}
				$check_member( new ReflectionClass( $word ), $kind, $member, $contexts[0] ?? null, $where, $args );
			}
			continue;
		}

	}
}

// 3. Upstream methods that must instantiate and call the class they were called on.
$late_static = 0;
$ancestors   = array();
foreach ( $hitobito as $c ) {
	for ( $p = $c->getParentClass(); $p; $p = $p->getParentClass() ) {
		if ( $is_upstream( $p ) ) {
			$ancestors[ $p->getName() ][] = $c;
		}
	}
}
foreach ( $ancestors as $name => $subclasses ) {
	$a = new ReflectionClass( $name );
	$t = ext_tokens( (string) $a->getFileName() );
	foreach ( $a->getMethods() as $m ) {
		if ( $m->getDeclaringClass()->getName() !== $name ) {
			continue;
		}
		$from = $m->getStartLine();
		$to   = $m->getEndLine();
		foreach ( $t as $i => $tok ) {
			if ( ! is_array( $tok ) || $tok[2] < $from || $tok[2] > $to ) {
				continue;
			}
			if ( T_NEW === $tok[0] ) {
				$j = ext_next( $t, $i );
				if ( null !== $j && 'self' === strtolower( ext_text( $t[ $j ] ) ) ) {
					foreach ( $subclasses as $c ) {
						$fail[] = sprintf( 'upstream %s::%s() uses `new self`: it creates a %s where the plugin needs its %s', $name, $m->getName(), $name, $c->getName() );
					}
				}
			}
			if ( T_STRING === $tok[0] && 'self' === strtolower( $tok[1] ) ) {
				$j = ext_next( $t, $i );
				$k = null !== $j ? ext_next( $t, $j ) : null;
				$l = null !== $k ? ext_next( $t, $k ) : null;
				if ( null !== $l && '::' === ext_text( $t[ $j ] ) && is_array( $t[ $k ] ) && T_STRING === $t[ $k ][0] && '(' === ext_text( $t[ $l ] ) ) {
					foreach ( $subclasses as $c ) {
						$own = ext_find( $c, 'method', $t[ $k ][1] );
						if ( $own && $is_hitobito( $own[0] ) ) {
							$fail[] = sprintf( 'upstream %s::%s() calls self::%s(), so %s\'s override is skipped (needs static::)', $name, $m->getName(), $t[ $k ][1], $c->getName() );
						}
					}
				}
			}
		}
		++$late_static;
	}
}

// 4. Hooks: fired by upstream, with enough arguments.
$fired_here = ext_fired_hooks( $hitobito_files );
$fired_up   = ext_fired_hooks( ext_release_files( $dir ) );
$hooks      = 0;
foreach ( $listened as $name => $uses ) {
	if ( isset( $fired_here[ $name ] ) ) {
		continue;
	}
	foreach ( $uses as $use ) {
		list( $accepted, $where ) = $use;
		if ( ! isset( $fired_up[ $name ] ) ) {
			$fail[] = "$where hooks into '$name', which upstream doesn't fire any more";
			continue;
		}
		$most = 0;
		foreach ( $fired_up[ $name ] as $call ) {
			$most = null === $call[1] || null === $most ? null : max( $most, $call[1] );
		}
		// An action fired without arguments still passes one empty argument.
		if ( null !== $most && $accepted > max( $most, 'action' === $fired_up[ $name ][0][0] ? 1 : 0 ) ) {
			$fail[] = "$where accepts $accepted argument(s) from '$name', which upstream fires with $most";
		}
	}
	++$hooks;
}

// ── report ──────────────────────────────────────────────────────────────────

$fail = array_values( array_unique( $fail ) );
foreach ( $fail as $f ) {
	echo "extensions: FAIL  $f\n";
}

ksort( $fork_dep );
echo "\nFork-only dependencies: an add-on on top of an unmodified upstream can't use these (" . count( $fork_dep ) . "):\n";
foreach ( $fork_dep as $what => $where ) {
	echo "  $what  ($where)\n";
}

if ( $fail ) {
	exit( 1 );
}
printf(
	"\nextensions: OK  %d overrides, %d upstream members, %d call sites, %d upstream hooks, %d upstream methods for late static binding\n",
	$overrides,
	count( $members ),
	$checked_calls,
	$hooks,
	$late_static
);
