# Upgrading from upstream

This plugin is a fork of [oidc-wp/openid-connect-generic](https://github.com/oidc-wp/openid-connect-generic).
Upstream's files are kept in place and the Hitobito behaviour is layered on top
as subclasses (`Hitobito_Plugin`, `Hitobito_Client_Wrapper`, …), so pulling in a
new upstream release should mostly be a merge rather than a rewrite.

Everything below is driven by one script:

```bash
bash tools/upstream/upstream.sh help
```

## How it works

Hand-diffing upstream release zips does not scale, and it loses the one thing
git is good at: knowing what *upstream* changed versus what *we* changed.

So the repo keeps a **vendor branch**, `upstream-vendor`: an orphan branch whose
commits are nothing but pristine upstream releases, one commit per release,
tagged `vendor/<version>`. That branch is recorded as an ancestor of `main`, so
`git merge` performs a real 3-way merge — it applies exactly upstream's delta
between two releases and only raises a conflict where we touched the same lines.

```
main            A───B───C───────M          M = merge of upstream 3.11.3
                       /       /
upstream-vendor  3.10.0──────3.11.3        pristine upstream, no Hitobito code
```

The merge base is what makes this work. Without it git would compare two
unrelated trees and every single file would conflict.

## Routine upgrade

```bash
# 1. Where are we?
bash tools/upstream/upstream.sh status

# 2. What is upstream about to change?
bash tools/upstream/upstream.sh preview 3.12.0

# 3. Merge it
bash tools/upstream/upstream.sh merge 3.12.0
```

`merge` handles these on its own:

- **Files this fork had deleted that upstream changed** (its GitHub workflows,
  PHPUnit suite, Gruntfile, lint configs) are restored from upstream rather than
  re-deleted on every release. They do not affect development here, and keeping
  them means these never show up as conflicts again.
- **Conflicts that are only renames.** When upstream edits a line this fork
  renamed (see [Running next to OpenID Connect Generic](#running-next-to-openid-connect-generic)),
  git reports a conflict although the difference is mechanical. `merge`
  re-merges those files with upstream's side normalized first, and resolves
  them automatically. Only genuine conflicts are left for you.
- **Fork invariants and renames** (see below) are re-applied and verified
  before the merge is committed.

If there are conflicts the script stops and lists them. Resolve by hand, using
the reference copies it prints, then:

```bash
bash tools/upstream/upstream.sh patch     # re-apply private -> protected, and the renames
bash tools/upstream/upstream.sh doctor    # verify nothing regressed
echo 3.12.0 > tools/upstream/UPSTREAM_VERSION
git add -A && git commit
```

When resolving by hand, a conflict on a line that only differs by names is
resolved by taking **upstream's** line: `patch` renames it afterwards.

Finally, share the vendor branch so every clone computes the same merge base:

```bash
bash tools/upstream/upstream.sh push
```

## Runtime dependencies are committed

Since upstream 3.11.3 the plugin has a real runtime dependency —
`firebase/php-jwt`, used to verify Hitobito ID token signatures — and
`bootstrap()` requires `vendor/autoload.php`. Without it every login dies with
`Class "Firebase\JWT\JWT" not found`.

So the **runtime** dependency tree is committed to the repository: a plain
checkout, and therefore any release zip, works with no build step. `.gitignore`
un-ignores exactly `vendor/autoload.php`, `vendor/composer/` and
`vendor/firebase/`; dev dependencies stay ignored, and `composer/installers`
is excluded because it is a composer-plugin that never loads at runtime.

**If an upstream merge changes `composer.json` or `composer.lock`, refresh it
and commit the result:**

```bash
composer install --no-dev --optimize-autoloader
```

```bash
git add vendor && git commit -m "Refresh bundled runtime dependencies"
```

Two safety nets, because this failure is invisible until someone else installs
the plugin:

- `upstream.sh verify` fails if fewer than five files under `vendor/` are
  tracked by git — which is what a stray `vendor/` line in `.gitignore` causes.
  Note git cannot re-include anything beneath an excluded *directory*, so a
  bare `vendor` rule silently defeats the un-ignore rules. That is exactly what
  the 3.11.3 merge reintroduced from upstream's `.gitignore`.
- If `vendor/autoload.php` is ever missing at runtime, `bootstrap()` shows an
  admin notice and returns instead of white-screening the site. Hitobito login
  becomes unavailable; nothing else breaks.

Running plain `composer install` (with dev dependencies) will rewrite the
autoload maps to include them. Re-run the `--no-dev` command above before
committing, or you will ship autoload maps referencing packages that are not
in the zip.

## Getting told about new releases

Upgrades happen locally, so the reminder should too:

```bash
bash tools/upstream/upstream.sh install-hooks
```

That installs `post-merge` and `post-checkout` hooks which print a short banner
when upstream has releases we have not merged. Removed again with
`uninstall-hooks`.

The hooks are built not to get in your way:

- git ignores the exit status of both, and every path through `notify` returns 0
- no network is touched more than once every 24h (`UPSTREAM_CHECK_INTERVAL`,
  in seconds)
- being offline is silent, and deliberately does *not* record a check, so the
  next pull retries instead of going quiet for a day
- nothing is printed when there is no news
- an existing hook that we did not write is never overwritten

They live in `.git/hooks`, which is not version controlled, so **each clone has
to run `install-hooks` once**. If you would rather not have hooks at all, the
scheduled CI job reports the same thing — see below.

## Fork invariants

The subclass layering only works because a handful of upstream members were
widened from `private` to `protected`, and two factory calls use `static`
instead of `self`. These are listed in
[`tools/upstream/fork-invariants.tsv`](tools/upstream/fork-invariants.tsv).

This is the dangerous part of an upgrade: a clean merge will happily restore
upstream's `private` keyword, and nothing fails until runtime — either a PHP
fatal on property access, or, worse, `new self()` silently instantiating the
upstream class instead of the Hitobito subclass, so the fork's behaviour just
quietly disappears.

```bash
bash tools/upstream/upstream.sh doctor   # fails if upstream's version is back
bash tools/upstream/upstream.sh patch    # re-applies them
bash tools/upstream/upstream.sh learn    # re-derive the list after refactors
```

`doctor` runs in CI on every push, and automatically as part of `merge`.

Two `new self()` calls are deliberately **not** listed —
`OpenID_Connect_Generic_Client_Wrapper::register()` and
`OpenID_Connect_Generic_Login_Form::register()`. Those are worked around by
overriding `register()` in the Hitobito subclass instead of editing upstream.

## Running next to OpenID Connect Generic

A site may run this plugin **and** the real OpenID Connect Generic plugin, for
example Hitobito for members and Entra ID for staff. The bundled upstream code
would otherwise share every global name with that install:

| shared name | what went wrong |
| --- | --- |
| classes `OpenID_Connect_Generic*`, functions `oidcg_*` | PHP fatal: *Cannot declare class* |
| Composer autoloader class | PHP fatal: this fork's `vendor/` came from upstream's, same suffix |
| hooks `openid-connect-generic-*` | Hitobito role mapping ran on the other plugin's logins |
| user meta `…-subject-identity` | each plugin overwrote the other's user links |
| session key `…-refresh`, meta `…-last-token-response` | each refreshed the other's tokens at the wrong IdP, then logged the user out |
| `?action=openid-connect-authorize` | one plugin answered the other's login callback |
| shortcodes, settings page slug, cron event, options, `OIDC_*` constants | whichever registered last won |

So every upstream name is renamed. The list lives in
[`tools/upstream/fork-renames.tsv`](tools/upstream/fork-renames.tsv) and is
applied like the invariants, only to every upstream-derived file at once
(`openid-connect-generic.php`, `includes/openid-connect-generic-*.php`,
`includes/functions.php`, upstream's tests, `phpstan.neon.dist`, `HOWTO.md`).
Filenames stay upstream's, so merges still line up file for file;
`Hitobito_Plugin::hitobito_autoload()` maps `Hitobito_Oidc_*` classes back to
them. The Composer autoloader gets its own name through
`config.autoloader-suffix` in `composer.json`.

- `patch` applies the renames (after the invariants), and running it twice
  changes nothing.
- `doctor` fails when an upstream name is back in any upstream-derived file,
  and when a row in `fork-renames.tsv` would make `patch` rewrite its own output.
- `verify` step 5 loads a pristine upstream release and this fork into one PHP
  process, the way WordPress does, and fails on any shared class, function, or
  upstream name in this fork's code (the Hitobito classes included).

**New upstream name?** If a release introduces a name under a new prefix,
`verify` step 5 names it. Add a row to `fork-renames.tsv`, run `patch`.

**No migration from 0.2.0.** The pre-release had no installs to carry over, so
a 0.2.0 site starts fresh: settings, user links and logs under the old names
are not read, and the redirect URI must be re-registered with Hitobito (the
settings page shows it). 0.2.0 kept its settings in upstream's own row,
`openid_connect_generic_settings` - `Hitobito_Option_Settings::OPTION_NAME`
never took effect, because upstream reads `self::OPTION_NAME`. They now live
in `hitobito_auth_settings`.

## What `doctor` cannot catch — run `verify`

Invariants are textual, and text stayed green through three separate fatals
during the 3.11.3 upgrade. Every one was an upstream API change that only PHP
itself can see. So there is a second check:

```bash
bash tools/upstream/upstream.sh verify
```

It loads the real class hierarchy with WordPress stubbed out, so PHP performs
its own compatibility checks. No database, no WordPress, no dev dependencies —
it uses a local `php` if there is one, otherwise a throwaway Docker container.
`merge` runs it automatically after committing.

It checks five things:

1. **Syntax** of every plugin file. Catches a method declared twice, which is
   what happens when the fork cherry-picked something upstream later shipped
   at a different position in the file.
2. **Declaration compatibility** — parents loaded before subclasses, so PHP
   raises *"must be compatible with"* itself. This is what catches an override
   that is missing a return type upstream has added.
3. **Override signatures** via reflection: return types and parameter counts
   against each parent. `__construct` is treated separately because PHP exempts
   it, though a constructor needing more arguments than its parent still breaks
   inherited callers.
4. **Runtime dependencies**: if `composer.json` requires anything beyond `php`,
   assert something loads `vendor/autoload.php`, that it exists, and that the
   class actually resolves. A package can sit in `vendor/` and still not be in
   the autoload map — that exact state broke every login after 3.11.3. Also
   that `vendor/autoload.php` uses the fork's own `autoloader-suffix`.
5. **Coexistence** with a real OpenID Connect Generic install, see
   [above](#running-next-to-openid-connect-generic).

### What even `verify` cannot catch

Call sites. `OpenID_Connect_Generic_Login_Form::register()` grew a third
argument in 3.11.3; the declaration is fine, the *call* in
`Hitobito_Plugin::init()` was wrong, and only executing that line reveals it.
That needs real static analysis:

```bash
composer phpstan
```

`phpstan.neon.dist` came back with the 3.11.3 merge. Run it once `vendor/` is
healthy.

Neither replaces logging in. This is an authentication plugin.

## Other things a merge can break, which no check covers:

- **Changed constructor signatures.** `Hitobito_Plugin::init()` calls
  `new OpenID_Connect_Generic_Client( … )` positionally. Upstream 3.11.3 grew
  that constructor from 10 to 14 arguments (`$endpoint_jwks`, `$issuer`,
  `$jwks_cache_ttl`, `$allow_internal_idp`). After any merge, check every
  upstream constructor the Hitobito classes call.
- **New hooks in upstream `register()` / `init()`.** The Hitobito subclasses
  mirror those method bodies, marked `← upstream` for easy diffing. If upstream
  adds a hook, mirror it.
- **New default settings** added in upstream `bootstrap()` need copying into
  `Hitobito_Option_Settings::get_tab_defaults()`.

Run `composer phpstan` and `composer phpunit` after every merge.

## First-time setup

Already done for this repo (base: 3.10.0), recorded in
`tools/upstream/UPSTREAM_VERSION`. For reference, seeding is:

```bash
bash tools/upstream/upstream.sh init <version-the-fork-branched-from>
```

`init` does not modify a single file — it only gives git a common ancestor,
using a merge with strategy `ours`.

## Continuous integration

CI runs on **Forgejo Actions**, hosted by Codeberg. Config:
[`.forgejo/workflows/upstream.yml`](.forgejo/workflows/upstream.yml).

Setup, once:

1. Repository → Settings → Units → tick **Actions**. No access request needed.
   (If the checkbox is missing, the instance has Actions disabled.)
2. Repository → Settings → Actions → **Runners** lists Codeberg's shared
   runners as *Global*, with *Idle* meaning online and waiting. Be aware this
   list confirms the labels **exist**, not that this repo may use them.

Two jobs:

| job | when | runner |
| --- | --- | --- |
| `fork-invariants` | push / PR touching upstream files or the tooling | `codeberg-tiny` |
| `upstream-release-check` | Mondays, or on demand | `codeberg-tiny-lazy` |

Codeberg asks that pipelines stay minimal — CI costs real money and energy — so
both jobs are text-only greps on the smallest runner, push runs are
path-filtered, and the weekly release check uses a **lazy** runner that may be
deferred up to 24h to ride spare load or solar availability. Nothing here is
time-critical. Please keep it that way if you extend the workflow.

`upstream-release-check` fails when upstream has published a release we have not
merged. The red build *is* the notification.

Codeberg's other hosted option, Woodpecker CI, would work too but needs an
access request and defines its crons in the UI rather than in the repo. Neither
is required — the script works fine run by hand.

### Gotchas

Hard-won, mostly the kind that fail silently rather than loudly:

- **`runs-on` labels.** Only `codeberg-tiny` / `-small` / `-medium` (each with
  a `-lazy` variant) exist. The Forgejo quick start's `docker` and GitHub's
  `ubuntu-latest` match nothing, and a wrong label does not fail — the job
  hangs on *"Waiting for a runner with the following label"* indefinitely.
- **The Actions sidebar lists workflows from the default branch.** While this
  workflow exists only on a feature branch, the sidebar will not show it — but
  runs triggered from that branch still appear. A missing sidebar entry is not
  evidence the file is wrong.
- **Filters swallow runs silently.** This workflow deliberately has no branch
  filter, because `branches: [main]` means a push to any other branch produces
  nothing at all: no run, no error, no queued job. The `paths:` filter has the
  same property — a commit touching only `includes/hitobito-*.php` correctly
  runs nothing. Prefer gating a job with `if:` over filtering the trigger.
- **Unset secrets expand to empty strings, not errors.** Never pass
  `token: ${{ secrets.X }}` to `actions/checkout` unless X is definitely set;
  an empty token fails with *"Input required and not supplied: token"*. This
  workflow references no secrets at all.
- **`'runs-on' key not defined in <job>` in the log is noise.** Runners emit it
  for jobs they are not executing. Read further down for the real failure.
- **RAM quota includes filesystem writes**, with 2 GB of scratch granted per
  container on top.
- **Public-repo requirement is not enforced.** Codeberg states hosted runners
  are for public repos under a free/libre licence. Private repos have been
  served anyway — treat that as goodwill you are relying on, not a guarantee.

> Terminology: it's "Forgejo Actions", not "Codeberg Actions" — Codeberg just
> hosts runners for it.
