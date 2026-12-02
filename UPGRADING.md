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
- **Constructor signatures.** `AuthFlowSync_Plugin::init()` calls
  `new OpenID_Connect_Generic_Client( … )` positionally; 3.11.3 grew it from
  10 to 14 arguments. Check every upstream constructor the Hitobito classes call.
- **Hooks in upstream `register()` / `init()`.** The Hitobito subclasses mirror
  those bodies (marked `← upstream`); mirror any new hook.
- **Upgrade steps in upstream `upgrade()`.** `AuthFlowSync_Plugin::upgrade()`
  replaces it: upstream compares the stored version with its own release
  numbers (`3.11.4`), and this plugin stores its 0.x version there, so every
  upstream step would run on every update. Decide per step whether it applies
  and port it against this plugin's version.
- **New defaults in upstream `bootstrap()`** go into
  `AuthFlowSync_Option_Settings::get_tab_defaults()`.
- **`composer.json` / `composer.lock` changed?** Refresh `vendor/`, see below.

## Checks

| command | what it does |
| --- | --- |
| `doctor` | Text check: fails if upstream's version of an invariant, an upstream name, or upstream's text domain is back, if a workflow other than this fork's `ci-*.yml` is tracked (it would run with this repository's secrets), if a `fork-renames.tsv` row would make `patch` rewrite its own output, if shipped PHP uses heredoc syntax or literal script/style tags, if an upstream PHP file lacks the `ABSPATH` guard, or if `phpcs.xml.dist`'s text domain differs from the plugin header. Runs in CI and in `merge`. |
| `patch` | Re-applies invariants, then renames, re-prunes tooling, rewrites upstream's text domain to the one from the plugin header, inserts missing `ABSPATH` guards. Idempotent. |
| `learn` | Re-derives `fork-invariants.tsv` from the current delta (after refactors). |
| `verify` | Loads the PHP with WordPress stubbed (local `php`, else a throwaway Docker container; no DB, no dev deps). |

`verify` steps:

1. **Syntax** of every plugin file (catches a method declared twice after a
   cherry-pick upstream later shipped elsewhere).
2. **`vendor/` committed**: fails if fewer than 5 files under `vendor/` are tracked.
3. **Classes** (`tools/upstream/verify.php`): parents loaded before subclasses
   so PHP raises *"must be compatible with"* (e.g. a missing return type
   upstream added); override return types and parameter counts via reflection
   (`__construct` separately — PHP exempts it, but needing more arguments than
   the parent still breaks callers); if `composer.json` requires more than
   `php`, that `vendor/autoload.php` is loaded, exists, uses the fork's
   `autoloader-suffix`, and the classes resolve.
4. **Text domain** via phpcs (skipped with a warning if `vendor/bin/phpcs` is missing).
5. **Coexistence**: loads a pristine upstream release and this fork in one PHP
   process and fails on any shared class, function or upstream name.

**What `verify` misses: call sites.** In 3.11.3,
`OpenID_Connect_Generic_Login_Form::register()` gained a third argument; the
declaration was fine, the call in `AuthFlowSync_Plugin::init()` was not. Only
`composer phpstan` (config: `phpstan.neon.dist`) finds that.

## WordPress.org plugin check

The plugin is published on WordPress.org as **`authflowsync-hitobito`** ("AuthFlow
Sync for Hitobito"; the first submission as `hitobito-auth` was refused because a
third-party project name may not lead the plugin name). The review and its automated
scan reject some things upstream does. These rules affect merges:

- **Text domain must be the slug, `authflowsync-hitobito`.** It is set in the
  `Text Domain:` header of `openid-connect-generic.php`, and `patch` rewrites
  upstream's domain to whatever the header says. `phpcs.xml.dist`
  (`WordPress.WP.I18n` → `text_domain`) must hold the same value; `doctor`
  fails if it doesn't. Slugs may not contain "wordpress", so the old
  `wordpress-hitobito-login` domain cannot come back.
- **No heredoc/nowdoc (`<<<`)** in shipped PHP
  (`PluginCheck.CodeAnalysis.Heredoc.NotAllowed`). Upstream's login button in
  `includes/openid-connect-generic-login-form.php` used one; it is now a
  `sprintf()`. A multi-line construct can't be a `fork-invariants.tsv` row, so
  `doctor` greps for it instead and `patch` does **not** fix it — if a merge
  brings one back, rewrite it by hand as `sprintf()` or plain strings.
- **Shortcode output is escaped with `esc_url()`**, not `esc_url_raw()`
  (`[authflowsync_auth_url]`, and the login button's `href`). Both are
  `fork-invariants.tsv` rows. `get_authentication_url()` itself stays raw:
  `wp_redirect()` uses it too, and `esc_url()` would turn `&` into `&#038;`.
- **No literal script or style tags in PHP**: scripts and styles are
  enqueued. Upstream's `remove_login_form()` printed one on `login_footer`
  (priority 99, after footer scripts are printed), so it now calls
  `wp_print_inline_script_tag()`. A multi-line edit, so `doctor` greps for the
  tags and `patch` does **not** fix it. The scan is textual: don't write the
  tags out in comments either.
- **Bundled libraries must be current.** `firebase/php-jwt` is `^7.2`, which
  needs PHP 8.0 (`Requires PHP: 8.0`). Upstream pins `^6.10` and `>=7.4`; both
  are `fork-invariants.tsv` rows on `composer.json`. When `patch` rewrites them,
  refresh `vendor/` (see below). php-jwt 7 rejects RSA keys under 2048 bits;
  the Hitobito instances (MiData, jubla.db, production and test) use 2048.
- **No `ini_set()`** in shipped code: PHP settings may not be changed
  globally. Upstream's `xdebug.var_display_max_depth` call in the log table is
  a `fork-invariants.tsv` row.
- **Every shipped PHP file refuses direct access** (`defined( 'ABSPATH' ) ||
  exit;`). Upstream's files have no guard, and an inserted line can't be a
  `fork-invariants.tsv` row, so `patch` inserts it after the file's first
  docblock in `openid-connect-generic.php`, `includes/openid-connect-generic-*.php`
  and `includes/functions.php` (new upstream files included), and `doctor`
  fails if one is missing. The Hitobito layer's own files carry it by hand.

Before uploading a release, run the [Plugin Check](https://wordpress.org/plugins/plugin-check/)
plugin (`wp plugin check authflowsync-hitobito`). It covers rules `doctor` doesn't.
The dev containers (`docker-compose.yml`) mount only the paths the release zip ships
into `wp-content/plugins/authflowsync-hitobito`, so Plugin Check, in the admin or
via WP-CLI, sees what WordPress.org receives. If you change what `.gitattributes`
export-ignores, update those mounts in both services.

## Fork invariants

Rows quote upstream's raw text. `doctor` and `patch` also match the renamed
form of that text (`fork-renames.tsv` applied), because once `patch` has run,
an upstream line sits in the file renamed and a raw match would miss it.

`tools/upstream/fork-invariants.tsv` lists the upstream members widened from
`private` to `protected`, and two factory calls changed from `self` to
`static`, which the subclasses rely on. **This is the dangerous part:** a clean
merge silently restores upstream's line, and it only fails at runtime — a fatal
on property access, or worse, `new self()` instantiating the upstream class so
the Hitobito behaviour quietly vanishes.

Deliberately **not** listed: `new self()` in
`OpenID_Connect_Generic_Client_Wrapper::register()` and
`OpenID_Connect_Generic_Login_Form::register()` — the Hitobito subclasses
override `register()` instead.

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

**New upstream name under a new prefix?** `verify` step 5 names it: add a row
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
  from upstream; `verify` step 2 catches it.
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
| `ci-tests.yml` | `phpunit` (MariaDB service, PHP 8.1), `phpstan`, `phpcs` (WordPress Coding Standards, `phpcs.xml.dist`), `plugin-check` (Plugin Check on the `git archive` export) | push to `main`, PRs, Mondays 06:00 UTC, manual; also called by `ci-release.yml` |
| `ci-upstream.yml` | `fork-invariants` (`doctor` + `verify`) | push to `main`, PRs, manual |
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
