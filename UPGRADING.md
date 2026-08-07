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

`merge` handles two things on its own:

- **Files this fork had deleted that upstream changed** (its GitHub workflows,
  PHPUnit suite, Gruntfile, lint configs) are restored from upstream rather than
  re-deleted on every release. They do not affect development here, and keeping
  them means these never show up as conflicts again.
- **Fork invariants** (see below) are re-applied and verified before the merge
  is committed.

If there are conflicts the script stops and lists them. Resolve by hand, using
the reference copies it prints, then:

```bash
bash tools/upstream/upstream.sh patch     # re-apply private -> protected
bash tools/upstream/upstream.sh doctor    # verify nothing regressed
echo 3.12.0 > tools/upstream/UPSTREAM_VERSION
git add -A && git commit
```

Finally, share the vendor branch so every clone computes the same merge base:

```bash
bash tools/upstream/upstream.sh push
```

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

## What `doctor` cannot catch

Invariants are textual. A merge can still break the fork in ways only PHP sees:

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
