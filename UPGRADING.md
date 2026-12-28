# Upgrading from upstream

This plugin is a fork of [oidc-wp/openid-connect-generic](https://github.com/oidc-wp/openid-connect-generic).
Upstream's files stay in place; the Hitobito behaviour is layered on top as
subclasses (`AuthFlowSync_Plugin`, `AuthFlowSync_Client_Wrapper`, …), so an upstream
release is a merge, not a rewrite. Everything runs through one script:

```bash
bash tools/upstream/upstream.sh help
```

## How it works

The orphan branch `upstream-vendor` holds only pristine upstream releases, one
commit each, tagged `vendor/<version>`. It is recorded as an ancestor of `main`,
so `git merge` is a real 3-way merge: it applies upstream's delta between two
releases and conflicts only where we touched the same lines. Without that merge
base every file would conflict.

```
main            A───B───C───────M          M = merge of upstream 3.11.3
                       /       /
upstream-vendor  3.10.0──────3.11.3        pristine upstream, no Hitobito code
```

The current base is recorded in `tools/upstream/UPSTREAM_VERSION` (seeded at
3.10.0 with `init <version>`, a merge with strategy `ours` that changes no files).

## Routine upgrade

```bash
bash tools/upstream/upstream.sh status          # where we are, what's next
bash tools/upstream/upstream.sh preview 3.12.0  # what upstream changes
bash tools/upstream/upstream.sh merge 3.12.0    # defaults to latest
bash tools/upstream/upstream.sh push            # share vendor branch + tags
```

`push` matters: every clone must compute the same merge base.

`merge` does on its own:

- **Restores files the fork had deleted but upstream changed**, instead of
  conflicting. `patch` then re-removes anything listed in
  `tools/upstream/pruned-upstream-tooling.txt` (upstream's npm/Grunt and GitHub
  workflow tooling; all `export-ignore`d, so never shipped anyway).
- **Auto-resolves rename-only conflicts** (upstream edited a line we only
  renamed) by re-merging with upstream's side normalized. Only real conflicts
  remain.
- Runs `patch` + `doctor`, writes `UPSTREAM_VERSION`, commits, then runs
  `verify`. A `verify` failure after commit means follow-up work (e.g.
  `composer install`), not a bad merge.

**On conflicts** the script stops, lists the files and prints reference copies
(`git show vendor/<old>:<path>`, `git show vendor/<new>:<path>`). Keep the
Hitobito changes, take upstream's new code. A line differing only by names:
take **upstream's** line, `patch` renames it. Then:

```bash
bash tools/upstream/upstream.sh patch
bash tools/upstream/upstream.sh doctor
bash tools/upstream/upstream.sh verify
echo 3.12.0 > tools/upstream/UPSTREAM_VERSION
git add -A && git commit          # or: git merge --abort
```

**After every merge**, by hand (no check covers these):

- `composer phpstan` and `composer phpunit`, then **log in for real**.
- **Hooks in upstream `init()`.** `AuthFlowSync_Plugin::init()` mirrors that body
  (marked `← upstream`), because it registers the Hitobito classes instead of
  upstream's; mirror any new hook. The other Hitobito classes call upstream's
  `register()` and `bootstrap()` and add their own hooks, so they need nothing.
- **New settings** go on a tab in `AuthFlowSync_Settings_Page::get_field_layout()`;
  `test_every_field_is_on_a_tab()` fails until they are. A setting this plugin
  doesn't support is marked hidden in `get_settings_fields()`.
- **Upgrade steps in upstream `upgrade()`.** `AuthFlowSync_Plugin::upgrade()`
  replaces it: upstream compares the stored version with its own release
  numbers (`3.11.4`), and this plugin stores its 0.x version there, so every
  upstream step would run on every update. Decide per step whether it applies
  and port it against this plugin's version.
- **New defaults in upstream `bootstrap()`** go into
  `AuthFlowSync_Option_Settings::get_tab_defaults()`.
- **`composer.json` / `composer.lock` changed?** Refresh `vendor/`, see below.
  `composer.json` is not renamed by `patch` (its classmap names upstream's
  files): keep its PSR-4 namespace `AuthFlowSyncOidc\` → `src/`, and leave out
  upstream's `prefix-dependencies` script and `strauss` settings (see "Runtime
  dependencies are committed").
- **Extension surface.** After raising `UPSTREAM_VERSION`, record the new
  release's extension points: `bash tools/upstream/upstream.sh surface --record`.

## Checks

| command | what it does |
| --- | --- |
| `doctor` | Text check: fails if an upstream name or upstream's text domain is back, if a workflow other than this fork's `ci-*.yml` is tracked (it would run with this repository's secrets), if a `fork-renames.tsv` row would make `patch` rewrite its own output, or if shipped PHP has a literal script or style tag. Runs in CI and in `merge`. |
| `patch` | Applies the renames, re-prunes tooling, rewrites upstream's text domain to the one from the plugin header. Idempotent. |
| `verify` | Loads the PHP with WordPress stubbed (local `php`, else a throwaway Docker container; no DB, no dev deps). |
| `extensions [version\|latest]` | Loads the Hitobito layer on a pristine upstream release (this fork's names applied) and checks what it needs from upstream. See "Extension points". |
| `surface [version\|latest] [--record]` | Compares upstream's public extension points with `tools/upstream/extension-surface.txt`. See "Extension points". |
| `delta` | Shows what this fork changed in upstream's files, with the fork's names applied to upstream first, so renames don't show up. `delta --stat` for the summary. Not a check: read it after a merge. |

`verify` steps:

1. **Classes** (`tools/upstream/verify.php`): loads every plugin file, parents
   before subclasses, so PHP raises syntax errors and *"must be compatible with"*
   (e.g. a missing return type upstream added); compares override return types
   and parameter counts via reflection; if `composer.json` requires more than
   `php`, checks that `vendor/autoload.php` is loaded, exists, uses the fork's
   `autoloader-suffix`, and that the classes resolve.
2. **Coexistence**: loads a pristine upstream release and this fork in one PHP
   process and fails on any shared class, function or upstream name.

`tests/phpunit/includes/hitobito-upstream-parity_test.php` checks that every hook
of upstream's `register()` methods, with its priority, is registered by the
Hitobito classes too. That includes the redirect URI callback and token refresh.

The other CI jobs cover the rest: phpcs the text domain and coding standards,
Plugin Check the WordPress.org rules (heredoc, `ABSPATH` guards, escaping).

**Call sites.** In 3.11.3, `OpenID_Connect_Generic_Login_Form::register()`
gained a third argument; the declaration was fine, the call in
`AuthFlowSync_Plugin::init()` was not. `extensions` now checks the number of
arguments of every call from the Hitobito layer into upstream, before a merge;
`composer phpstan` checks it after one.

## WordPress.org plugin check

The plugin is published on WordPress.org as **`authflowsync-hitobito`** ("AuthFlow
Sync for Hitobito"; the first submission as `hitobito-auth` was refused because a
third-party project name may not lead the plugin name). The review and its automated
scan reject some things upstream does. These rules affect merges:

- **Text domain must be the slug, `authflowsync-hitobito`.** It is set in the
  `Text Domain:` header of `openid-connect-generic.php`, and `patch` rewrites
  upstream's domain to whatever the header says. `phpcs.xml.dist`
  (`WordPress.WP.I18n` → `text_domain`) must hold the same value, or phpcs fails. Slugs may not contain "wordpress", so the old
  `wordpress-hitobito-login` domain cannot come back.
- **No heredoc/nowdoc (`<<<`)** in shipped PHP: use `sprintf()`.
- **Shortcode output is escaped with `esc_url()`**, not `esc_url_raw()`.
  `get_authentication_url()` itself stays raw: `wp_redirect()` uses it too, and
  `esc_url()` would turn `&` into `&#038;`.
- **No literal script or style tags in PHP**: enqueue scripts and styles, or use
  `wp_print_inline_script_tag()` where enqueueing is too late. `doctor` greps
  for the tags. The scan is textual: don't write the tags out in comments either.
- **Bundled libraries must be current** (`firebase/php-jwt` 7).
- **No `ini_set()`** in shipped code.
- **Every shipped PHP file that runs code refuses direct access**
  (`defined( 'ABSPATH' ) || exit;`).

Upstream follows these rules itself from 3.13
([PR #725](https://github.com/oidc-wp/openid-connect-generic/pull/725)). Up to
3.12.x this fork carries the changes itself; a merge keeps them, and Plugin Check
in CI fails if upstream adds new code that breaks a rule. If a merge conflicts on
one of these lines from 3.13 on, take upstream's.

Before uploading a release, run the [Plugin Check](https://wordpress.org/plugins/plugin-check/)
plugin (`wp plugin check authflowsync-hitobito`). It covers rules `doctor` doesn't.
The dev containers (`docker-compose.yml`) mount only the paths the release zip ships
into `wp-content/plugins/authflowsync-hitobito`, so Plugin Check, in the admin or
via WP-CLI, sees what WordPress.org receives. If you change what `.gitattributes`
export-ignores, update those mounts in both services.

## Extension points

The Hitobito layer (`includes/hitobito-*.php`) changes upstream's behaviour
only from the outside: hooks, subclasses that call upstream's method and add
to it (`parent::register()`, `parent::bootstrap()`), and the public
`get_field_layout()`. Upstream's own files differ from the release only in the
plugin header, `VERSION`, the copyright lines and the last lines of
`openid-connect-generic.php` (`bash tools/upstream/upstream.sh delta`).

Upstream treats protected members as unstable: they may change in any release
([discussion #765](https://github.com/oidc-wp/openid-connect-generic/discussions/765)).
Override as little as possible, and use a hook where there is one. An
overridden method doesn't get upstream's later fixes, security fixes included.

**Every method that overrides an upstream method is marked `#[\Override]`**
(constructors excepted: PHP doesn't allow it there). On PHP 8.3+ PHP itself
then refuses an override whose upstream method was renamed or removed; on 8.2
`extensions` does.

### `extensions`: does the Hitobito layer fit a release?

`bash tools/upstream/upstream.sh extensions [version|latest]` (default: the
base in `UPSTREAM_VERSION`) extracts that pristine release, applies this fork's
names, and loads the Hitobito layer on top of it instead of on the bundled copy
(`tools/upstream/extensions.php`). No database, no network besides fetching
upstream's tags, no secrets; the same release always gives the same result.

- PHP refuses incompatible overrides (signatures, `final`).
- Every override is marked `#[\Override]`; every marked method overrides a
  non-private upstream method. A private upstream method is never replaced.
- Every upstream member the layer uses (`$this->…`, `parent::…`, `self::…`,
  `AuthFlowSync_Oidc_…::…`, `new AuthFlowSync_Oidc_…`) exists, is visible from
  there, and takes the number of arguments passed.
- Upstream methods of the classes the layer extends use `new static` and
  `static::` where the layer replaces something, not `new self` / `self::`.
- Every upstream hook the layer hooks into is still fired (also by WP-Cron),
  with at least as many arguments as the callback accepts.

It ends with the **fork-only dependencies**: overrides and protected members.
A plugin on top of an unmodified OpenID Connect Generic can't use these; they
are why this plugin bundles upstream's code. That list is also the answer to
discussion #765's question to fork maintainers.

### `surface`: when could this plugin be an add-on?

`bash tools/upstream/upstream.sh surface [version|latest]` lists upstream's
public extension points, under upstream's own names: every hook with its
argument count, the global functions, the `OIDC_*` constants, the shortcodes,
and hooks that hand out a service container or provider (`service-hook`).
It fails when the list differs from `tools/upstream/extension-surface.txt`.

CI runs both against the base on every push and PR (the recorded surface must
match the base), and against upstream's latest release every Monday
(`upstream-extensibility` in `ci-upstream.yml`). A red Monday run means one of:

- the Hitobito layer would not fit the new release: fix it before merging;
- upstream added or removed extension points. Check whether a new one can
  replace a fork-only dependency. Upstream plans to let plugins "replace or
  wrap its services" in 4.0; once every fork-only dependency has a public
  replacement, this plugin can require OpenID Connect Generic instead of
  bundling it. Then record the new state with `surface <version> --record`
  (only after merging that release, so the base check stays green).

## Running next to OpenID Connect Generic

A site may run this plugin and the real OpenID Connect Generic (e.g. Hitobito
for members, Entra ID for staff). Shared global names broke that:

| shared name | failure |
| --- | --- |
| classes `OpenID_Connect_Generic*`, functions `oidcg_*` | fatal: *Cannot declare class* |
| Composer autoloader class (same suffix as upstream's) | fatal |
| hooks `openid-connect-generic-*` | Hitobito role mapping ran on the other plugin's logins |
| user meta `…-subject-identity` | each overwrote the other's user links |
| session key `…-refresh`, meta `…-last-token-response` | tokens refreshed at the wrong IdP, user logged out |
| `?action=openid-connect-authorize` | one plugin answered the other's callback |
| shortcodes, settings slug, cron event, options, `OIDC_*` constants | last registered wins |

So every upstream name is renamed per `tools/upstream/fork-renames.tsv`,
applied by `patch` to all upstream-derived files (`openid-connect-generic.php`,
`includes/openid-connect-generic-*.php`, `includes/functions.php`, upstream's
tests, `phpstan.neon.dist`, `HOWTO.md`). Filenames stay upstream's so merges
line up; `AuthFlowSync_Plugin::authflowsync_autoload()` maps `AuthFlowSync_Oidc_*` classes
to them. The Composer autoloader is renamed via `config.autoloader-suffix` in
`composer.json`.

**New upstream name under a new prefix?** `verify` step 2 names it: add a row
to `fork-renames.tsv`, run `patch`.

**No migration from 0.2.0** (no installs existed): old settings, user links and
logs are not read, and the redirect URI must be re-registered with Hitobito
(shown on the settings page). Settings now live in `authflowsync_settings`;
0.2.0 actually used upstream's `openid_connect_generic_settings`, because
upstream reads `self::OPTION_NAME`.

## Runtime dependencies are committed

Since 3.11.3, `bootstrap()` requires `vendor/autoload.php` for `firebase/php-jwt`
(ID token signature checks); without it every login fails with
`Class "Firebase\JWT\JWT" not found`. So the runtime tree is committed and a
checkout or release zip needs no build step. `.gitignore` un-ignores only
`vendor/autoload.php`, `vendor/composer/`, `vendor/firebase/`;
`vendor/composer/installers/` (a composer plugin, never loaded) and dev
dependencies stay ignored.

Upstream's release builds (from 3.13) carry php-jwt under their own namespace
in `vendor-prefixed/`, made by Strauss on `composer install`. This fork keeps
the plain `vendor/firebase/`: upstream's `bootstrap()` aliases those classes
under the prefixed names (`AuthFlowSyncOidc\Vendor\Firebase\JWT\*` here) when
no prefixed copy exists. So `scripts/prefix-dependencies.php` is pruned, and
`composer.json` has no `prefix-dependencies` script or `strauss` settings.

If a merge changes `composer.json` or `composer.lock`:

```bash
composer install --no-dev --optimize-autoloader
git add vendor && git commit -m "Refresh bundled runtime dependencies"
```

Gotchas:

- Plain `composer install` writes dev packages into the autoload maps. Re-run
  the `--no-dev` command before committing.
- A bare `vendor` rule in `.gitignore` excludes the directory, and git cannot
  re-include anything beneath it. The 3.11.3 merge brought exactly that back
  from upstream; in CI, `verify` then fails because `vendor/autoload.php` is missing.
- If `vendor/autoload.php` is missing at runtime, `bootstrap()` shows an admin
  notice and returns: Hitobito login is unavailable, the site keeps working.

## Release notifications

```bash
bash tools/upstream/upstream.sh install-hooks    # once per clone; uninstall-hooks to remove
```

Installs `post-merge` / `post-checkout` hooks that print a banner when upstream
has unmerged releases. They always exit 0, hit the network at most once per
`UPSTREAM_CHECK_INTERVAL` seconds (default 86400), stay silent offline (and
retry next time) or when there is no news, and never overwrite a foreign hook.
`.git/hooks` is not versioned, hence once per clone. CI reports the same.

## CI (GitHub Actions)

Workflows live in `.github/workflows/` and are named `ci-*.yml` on purpose:
`patch` prunes upstream's own workflow files by path
(`pruned-upstream-tooling.txt` lists `.github/workflows/release.yml`, among
others), so a fork workflow with one of upstream's names would be deleted by
the next merge, or would conflict with it. Keep the prefix for new workflows.

| workflow | job | when |
| --- | --- | --- |
| `ci-tests.yml` | `phpunit` (MariaDB service, PHP 8.2), `phpstan`, `phpcs` (WordPress Coding Standards, `phpcs.xml.dist`), `plugin-check` (Plugin Check on the `git archive` export) | push to `main`, PRs, Mondays 06:00 UTC, manual; also called by `ci-release.yml` |
| `ci-upstream.yml` | `fork-invariants` (`doctor` + `verify`; the job keeps its old name, a branch rule may refer to it) | push to `main`, PRs, manual |
| | `upstream-release-check` (`check`) | Mondays 06:00 UTC, or manual |
| `ci-release.yml` | `check-version` → `tests` → `build` (zip, archive check, `doctor`, Plugin Check) → `github-release` → `wporg` | tag `v*` (`-alpha.N`/`-beta.N`/`-rc.N`: pre-release, GitHub only); manual run = dry run (zip as artifact, nothing published) |

A red `upstream-release-check` *is* the notification: upstream has a release
we have not merged (`upstream.sh status`).

Setup, once (Settings → Secrets and variables → Actions):

- environment `wordpress-org` (Settings → Environments): required reviewers
  (approve each WordPress.org deploy), deployment refs limited to tags `v*`, and
  the **environment** secrets `SVN_USERNAME` / `SVN_PASSWORD` (a WordPress.org
  account with commit access; the SVN password from the wordpress.org profile's
  Account & Security, not the login password). Not repository secrets: any
  workflow on any branch can read those.
- variable `WPORG_DEPLOY` = `true` to deploy tags to WordPress.org. Without it a
  tag only creates the GitHub Release.
- variable `WPORG_SLUG` if the WordPress.org slug is not `authflowsync-hitobito`.
- a tag ruleset for `v*` (only maintainers create release tags). `check-version`
  also refuses to publish a tag whose commit is not on `main`.

Actions are pinned to commit SHAs (comment = version); bump them deliberately.

The Group Explorer (`tools/hitobito-group-explorer`) is a public submodule,
referenced by HTTPS in `.gitmodules`, so CI and every clone fetch it without
credentials. `git archive` never includes submodules, so `build` adds its
`dist/hitobito-group-explorer.html` as `assets/hitobito-group-explorer.html`.
Existing clones that still have the old SSH URL: `git submodule sync`.

The `wporg` job deploys exactly the checked zip: it syncs it into SVN `trunk/`,
`.wordpress-org/` into SVN `assets/` (banners, icons, screenshots), copies
`trunk` to `tags/<version>` and refuses to overwrite an existing tag.

Releasing: bump `Version:` and `const VERSION` in `openid-connect-generic.php`
and `Stable tag:` in `readme.txt` (`check-version` fails on any mismatch),
add the changelog entry, then `git tag v<version> && git push origin v<version>`.

Pre-releases: tag `v<X.Y.Z>-alpha.N`, `-beta.N` or `-rc.N` (e.g. `v0.4.0-rc.1`).
`Version:`, `const VERSION` and `Stable tag:` carry the full version (`0.4.0-rc.1`):
Plugin Check reports `Stable tag` != `Version` as an error. Harmless, since a
pre-release never reaches WordPress.org; the next stable release sets all three again.
The result is a GitHub Release marked *Pre-release* (never *Latest*), with the zip
for testers; the `wporg` job is skipped, because everything in WordPress.org SVN
reaches every site. PHP's `version_compare()` orders `0.4.0-rc.1` before `0.4.0`.
Other tag shapes (`v1.0`, `v1.0.0-test`) fail `check-version`.
`check-version` also refuses a version that is not newer than every existing
`v*` tag (`v1.2.3` after `v1.3.2`, or `v1.3.2-rc.1` after `v1.3.2`): sites would
never update to it. Comparison and its self-test: `tools/release/check-version-order.py`
(`--self-test` runs the cases).

Local runs: `ci-local -l` lists the jobs, `ci-local -W .github/workflows/ci-tests.yml -j phpunit`
runs one with act. The MariaDB service is reached on `127.0.0.1` both on GitHub
and under act (published port, job on the host network); not as `db`, which
under act can resolve to another database. `plugin-check` does not run under
act (wp-env refuses to run as root): use the dev container's `plugin-check`.

Gotchas:

- **`schedule` runs only from the default branch**, and GitHub disables
  scheduled workflows in public repositories after 60 days without activity
  (Actions tab → enable again).
- **Unset secrets expand to empty strings.** The jobs that need one check it
  and fail with a message saying which.
- **`pull_request` from forks** gets no secrets; only `ci-release.yml` uses any.
