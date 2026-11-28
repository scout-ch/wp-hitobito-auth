#!/usr/bin/env bash
#
# Upstream sync helper.
#
# Maintains a "vendor branch": an orphan branch holding pristine upstream
# releases, one commit each. Being an ancestor of main, it lets `git merge` do
# a real 3-way merge instead of hand-diffing release zips. See UPGRADING.md.
#
#   bash tools/upstream/upstream.sh <command>
#
# Run `bash tools/upstream/upstream.sh help` for the command list.

set -euo pipefail

UPSTREAM_URL="${UPSTREAM_URL:-https://github.com/oidc-wp/openid-connect-generic.git}"
UPSTREAM_REMOTE="upstream"

# Upstream tags live in their own ref namespace so they never show up in
# `git tag` or get pushed to origin by accident.
TAG_NS="refs/upstream-tags"

VENDOR_BRANCH="upstream-vendor"
VENDOR_TAG_PREFIX="vendor"

REPO_ROOT="$(git rev-parse --show-toplevel)"
VERSION_FILE="${REPO_ROOT}/tools/upstream/UPSTREAM_VERSION"
INVARIANTS_FILE="${REPO_ROOT}/tools/upstream/fork-invariants.tsv"
RENAMES_FILE="${REPO_ROOT}/tools/upstream/fork-renames.tsv"
PRUNED_TOOLING_FILE="${REPO_ROOT}/tools/upstream/pruned-upstream-tooling.txt"

# Pristine upstream copy extracted by `verify` for the coexistence check.
# Inside the repo so the docker fallback's /app mount can see it; gitignored.
PRISTINE_DIR="${REPO_ROOT}/tools/upstream/.pristine"

# Repo-relative paths `patch` rewrote this run, so `merge` can stage exactly
# those instead of guessing (or sweeping unrelated edits in with `git add -A`).
PATCHED_FILES=()

# Upstream's own gettext text domain. Every __(), _e(), _n() etc. call it
# ships still names this literal, and a plain 3-way merge brings that literal
# straight back in any file upstream touches - unlike the private/protected
# edits in fork-invariants.tsv, this affects hundreds of call sites across
# every upstream-derived file, so it gets its own dynamic fix (below) instead
# of one fork-invariants.tsv row per call site.
UPSTREAM_TEXT_DOMAIN="daggerhart-openid-connect-generic"

# ── output helpers ──────────────────────────────────────────────────────────

if [ -t 1 ]; then
	C_RESET=$'\033[0m'; C_BOLD=$'\033[1m'; C_DIM=$'\033[2m'
	C_RED=$'\033[31m'; C_GREEN=$'\033[32m'; C_YELLOW=$'\033[33m'
else
	C_RESET=''; C_BOLD=''; C_DIM=''; C_RED=''; C_GREEN=''; C_YELLOW=''
fi

info() { echo "${C_BOLD}[upstream]${C_RESET} $*"; }
warn() { echo "${C_YELLOW}[upstream] $*${C_RESET}" >&2; }
die()  { echo "${C_RED}[upstream] error: $*${C_RESET}" >&2; exit 1; }

# ── plumbing ────────────────────────────────────────────────────────────────

# Ensure the upstream remote exists and points where we expect.
ensure_remote() {
	if git remote get-url "$UPSTREAM_REMOTE" >/dev/null 2>&1; then
		local current
		current="$(git remote get-url "$UPSTREAM_REMOTE")"
		if [ "$current" != "$UPSTREAM_URL" ]; then
			warn "remote '${UPSTREAM_REMOTE}' points at ${current}, updating to ${UPSTREAM_URL}"
			git remote set-url "$UPSTREAM_REMOTE" "$UPSTREAM_URL"
		fi
	else
		info "adding remote '${UPSTREAM_REMOTE}' -> ${UPSTREAM_URL}"
		git remote add "$UPSTREAM_REMOTE" "$UPSTREAM_URL"
	fi
}

# Fetch upstream tags into our private namespace. No branches, no clutter.
fetch_upstream() {
	ensure_remote
	info "fetching upstream tags from ${UPSTREAM_URL}"
	git fetch --quiet --no-tags "$UPSTREAM_REMOTE" "+refs/tags/*:${TAG_NS}/*"
}

# All upstream release versions, oldest first.
upstream_versions() {
	git for-each-ref --format='%(refname:strip=2)' "${TAG_NS}/" \
		| grep -E '^[0-9]+\.[0-9]+(\.[0-9]+)?$' \
		| sort -V
}

latest_upstream_version() {
	upstream_versions | tail -n 1
}

upstream_ref() {
	echo "${TAG_NS}/$1"
}

require_upstream_version() {
	local version="$1"
	git rev-parse --verify --quiet "$(upstream_ref "$version")^{commit}" >/dev/null \
		|| die "unknown upstream version '${version}'. Run '$0 list' (after '$0 fetch')."
}

# The version this fork is currently based on.
current_base() {
	if [ -f "$VERSION_FILE" ]; then
		tr -d '[:space:]' < "$VERSION_FILE"
	else
		echo ""
	fi
}

vendor_branch_exists() {
	git rev-parse --verify --quiet "refs/heads/${VENDOR_BRANCH}" >/dev/null
}

# A fresh clone gets origin/upstream-vendor but no local branch of that name,
# so adopt it rather than telling the user to re-run init (which would build a
# second, unrelated vendor history and silently break every future merge base).
ensure_vendor_branch() {
	vendor_branch_exists && return 0

	if git rev-parse --verify --quiet "refs/remotes/origin/${VENDOR_BRANCH}" >/dev/null; then
		git branch --quiet "$VENDOR_BRANCH" "origin/${VENDOR_BRANCH}"
		info "adopted ${VENDOR_BRANCH} from origin"
		return 0
	fi

	return 1
}

# Version currently at the tip of the vendor branch, derived from git rather
# than from the version file so the two can be cross-checked.
vendor_head_version() {
	vendor_branch_exists || return 0
	git for-each-ref --format='%(refname:strip=3)' "refs/tags/${VENDOR_TAG_PREFIX}/" \
		| while read -r v; do
			if [ "$(git rev-parse "refs/tags/${VENDOR_TAG_PREFIX}/${v}^{commit}")" \
			   = "$(git rev-parse "refs/heads/${VENDOR_BRANCH}")" ]; then
				echo "$v"
			fi
		done | sort -V | tail -n 1
}

# NOTE: no require_clean_worktree() here on purpose. Two git binaries on a
# Windows box (Git for Windows vs MSYS2) write incompatible index stat data,
# so `git status` reported "modified" for CRLF/LF files that had not changed.
# Addressed directly instead: `merge` stages only the paths it touched, and
# git itself still refuses a merge that would overwrite real local changes.

# Point the vendor branch at an upstream release, using pure plumbing so the
# working tree is never touched — no branch switching, no risk to the local
# WordPress dev environment bind-mounted into this directory.
vendor_commit() {
	local version="$1"
	local tree parent commit
	tree="$(git rev-parse "$(upstream_ref "$version")^{tree}")"

	if vendor_branch_exists; then
		parent="$(git rev-parse "refs/heads/${VENDOR_BRANCH}")"
		if [ "$(git rev-parse "${parent}^{tree}")" = "$tree" ]; then
			echo "$parent"
			return 0
		fi
		commit="$(git commit-tree "$tree" -p "$parent" \
			-m "Upstream openid-connect-generic ${version}")"
	else
		commit="$(git commit-tree "$tree" \
			-m "Upstream openid-connect-generic ${version}")"
	fi

	git update-ref "refs/heads/${VENDOR_BRANCH}" "$commit"
	git tag -f "${VENDOR_TAG_PREFIX}/${version}" "$commit" >/dev/null
	echo "$commit"
}

# Paths that exist in this repo and also came from upstream — the files a
# merge can actually touch.
tracked_upstream_paths() {
	git ls-files -- \
		'openid-connect-generic.php' \
		'includes/openid-connect-generic-*.php' \
		'includes/functions.php' \
		'css/styles-admin.css' \
		'languages/*' \
		'readme.txt' 'CHANGELOG.md' 'SECURITY.md' 'codecov.yml' \
		'composer.json' 'wp-cli.yml' \
		'tools/apache/*' 'tools/php/*' 'docker-compose.yml'
}

# ── commands ────────────────────────────────────────────────────────────────

cmd_fetch() {
	fetch_upstream
	info "$(upstream_versions | wc -l | tr -d ' ') upstream releases available, latest: $(latest_upstream_version)"
}

cmd_list() {
	if [ -z "$(upstream_versions)" ]; then
		die "no upstream tags known yet. Run '$0 fetch' first."
	fi
	local base
	base="$(current_base)"
	upstream_versions | while read -r v; do
		if [ "$v" = "$base" ]; then
			echo "  ${C_GREEN}${v}${C_RESET}  ${C_DIM}<- current base${C_RESET}"
		else
			echo "  ${v}"
		fi
	done
}

cmd_status() {
	local base latest vendor_v newer
	base="$(current_base)"
	latest="$(latest_upstream_version || true)"
	vendor_v="$(vendor_head_version || true)"

	echo
	echo "  ${C_BOLD}fork base${C_RESET}        ${base:-${C_RED}not initialised${C_RESET}}"
	echo "  ${C_BOLD}vendor branch${C_RESET}    ${vendor_v:-${C_DIM}absent${C_RESET}}"
	echo "  ${C_BOLD}latest upstream${C_RESET}  ${latest:-${C_DIM}unknown - run '$0 fetch'${C_RESET}}"
	echo

	if [ -z "$base" ]; then
		echo "  Run: ${C_BOLD}$0 init <version>${C_RESET}   (the release this fork was branched from)"
		echo
		return 0
	fi

	if [ -n "$latest" ]; then
		newer="$(upstream_versions | sed -n "/^${base}\$/,\$p" | tail -n +2)"
		if [ -z "$newer" ]; then
			echo "  ${C_GREEN}Up to date with upstream.${C_RESET}"
		else
			echo "  ${C_YELLOW}Behind upstream by $(echo "$newer" | wc -l | tr -d ' ') release(s):${C_RESET}"
			echo "$newer" | sed 's/^/    /'
			echo
			echo "  Next: ${C_BOLD}$0 preview ${latest}${C_RESET} then ${C_BOLD}$0 merge ${latest}${C_RESET}"
		fi
	fi
	echo
}

# CI-friendly: quiet, exits 1 when a newer upstream release exists.
cmd_check() {
	fetch_upstream >/dev/null
	local base latest
	base="$(current_base)"
	latest="$(latest_upstream_version)"
	[ -n "$base" ] || die "no base version recorded in ${VERSION_FILE}"

	echo "base=${base}"
	echo "latest=${latest}"
	if [ "$base" = "$latest" ]; then
		echo "status=up-to-date"
		return 0
	fi
	echo "status=behind"
	echo "pending=$(upstream_versions | sed -n "/^${base}\$/,\$p" | tail -n +2 | tr '\n' ',' | sed 's/,$//')"
	return 1
}

# ── local notification ──────────────────────────────────────────────────────

HOOK_MARKER='# managed by tools/upstream/upstream.sh'
HOOK_NAMES="post-merge post-checkout"

# Print a banner when upstream has releases we have not merged.
#
# Runs from a git hook, so the rules are: never block, never fail, never be
# noisy when there is nothing to say, and never hit the network more than
# once a day. Every failure path is a silent success.
cmd_notify() {
	local interval stamp now last base newer count

	base="$(current_base)"
	[ -n "$base" ] || return 0

	interval="${UPSTREAM_CHECK_INTERVAL:-86400}"
	stamp="$(git rev-parse --git-dir)/upstream-check-stamp"
	now="$(date +%s 2>/dev/null || echo 0)"
	[ "$now" != "0" ] || return 0

	if [ -f "$stamp" ]; then
		last="$(cat "$stamp" 2>/dev/null || echo 0)"
		case "$last" in
			''|*[!0-9]*) last=0 ;;
		esac
		[ "$(( now - last ))" -ge "$interval" ] || return 0
	fi

	# Offline, DNS down, GitHub unreachable — all silent. Do not stamp, so the
	# next pull retries rather than going quiet for a day.
	fetch_upstream >/dev/null 2>&1 || return 0
	echo "$now" > "$stamp" 2>/dev/null || true

	newer="$(upstream_versions 2>/dev/null | sed -n "/^${base}\$/,\$p" | tail -n +2)"
	[ -n "$newer" ] || return 0

	count="$(echo "$newer" | wc -l | tr -d ' ')"
	echo
	echo "  ${C_YELLOW}${C_BOLD}upstream${C_RESET} openid-connect-generic has ${count} release(s) we have not merged."
	echo "  ${C_DIM}on ${base}, latest is $(echo "$newer" | tail -n 1)${C_RESET}"
	echo "  ${C_DIM}review:${C_RESET} bash tools/upstream/upstream.sh preview"
	echo
	return 0
}

cmd_install_hooks() {
	local hooks_dir hook name
	hooks_dir="$(git rev-parse --git-path hooks)"
	mkdir -p "$hooks_dir"

	for name in $HOOK_NAMES; do
		hook="${hooks_dir}/${name}"
		if [ -e "$hook" ] && ! grep -qF "$HOOK_MARKER" "$hook" 2>/dev/null; then
			warn "skipping ${name}: a hook we did not write is already there"
			warn "  inspect ${hook}, remove it, then re-run"
			continue
		fi

		cat > "$hook" <<EOF
#!/bin/sh
${HOOK_MARKER}
#
# Reports an unmerged upstream release. Cannot get in your way: all paths
# return 0, failures are silent, and it hits the network at most once every
# 24h (UPSTREAM_CHECK_INTERVAL, seconds).
#
# Install/remove: upstream.sh install-hooks / uninstall-hooks
command -v bash >/dev/null 2>&1 || exit 0
bash "\$(git rev-parse --show-toplevel)/tools/upstream/upstream.sh" notify 2>/dev/null || true
exit 0
EOF
		chmod +x "$hook" 2>/dev/null || true
		info "installed ${name}"
	done

	echo
	info "you will be told after a 'git pull' or branch checkout, at most once a day"
	info "${C_DIM}these live in .git/hooks and are not version controlled -${C_RESET}"
	info "${C_DIM}every clone needs to run install-hooks once${C_RESET}"
}

cmd_uninstall_hooks() {
	local hooks_dir hook name removed=0
	hooks_dir="$(git rev-parse --git-path hooks)"

	for name in $HOOK_NAMES; do
		hook="${hooks_dir}/${name}"
		if [ -e "$hook" ] && grep -qF "$HOOK_MARKER" "$hook" 2>/dev/null; then
			rm -f "$hook"
			info "removed ${name}"
			removed=$((removed + 1))
		fi
	done

	[ "$removed" -gt 0 ] || info "nothing of ours was installed"
}

# Show what upstream itself changed between our base and a target release.
cmd_preview() {
	local target="${1:-}"
	local base
	base="$(current_base)"
	[ -n "$base" ] || die "no base version recorded. Run '$0 init <version>' first."
	[ -n "$target" ] || target="$(latest_upstream_version)"
	require_upstream_version "$base"
	require_upstream_version "$target"

	info "upstream changes ${base} -> ${target}"
	echo
	echo "${C_BOLD}Files this fork tracks (these can conflict):${C_RESET}"
	local paths
	paths="$(tracked_upstream_paths)"
	# shellcheck disable=SC2086
	git diff --stat "$(upstream_ref "$base")" "$(upstream_ref "$target")" -- $paths \
		| sed 's/^/  /'
	echo
	echo "${C_BOLD}Everything upstream changed:${C_RESET}"
	git diff --stat "$(upstream_ref "$base")" "$(upstream_ref "$target")" \
		| tail -n 1 | sed 's/^/  /'
	echo
	echo "${C_DIM}  Full diff:  git diff ${TAG_NS}/${base} ${TAG_NS}/${target}${C_RESET}"
	echo
}

# Show what this fork changed relative to its upstream base.
cmd_delta() {
	local base paths
	base="$(current_base)"
	[ -n "$base" ] || die "no base version recorded. Run '$0 init <version>' first."
	require_upstream_version "$base"
	paths="$(tracked_upstream_paths)"

	info "this fork vs upstream ${base}"
	echo
	# shellcheck disable=SC2086
	git diff --stat "$(upstream_ref "$base")" HEAD -- $paths | sed 's/^/  /'
	echo
	echo "${C_DIM}  Full diff:  git diff ${TAG_NS}/${base} HEAD -- <path>${C_RESET}"
	echo
}

# ── fork invariants ─────────────────────────────────────────────────────────
#
# Subclassing upstream relies on a few members widened private -> protected and
# two factories using `static` over `self`. A merge can quietly restore
# upstream's lines, and the breakage is a runtime fatal, not a conflict.
# These commands make that class of regression impossible to miss.

# Emit "path<TAB>upstream-text<TAB>fork-text" for each invariant.
read_invariants() {
	[ -f "$INVARIANTS_FILE" ] || die "missing ${INVARIANTS_FILE}"
	# Strip CR defensively. .gitattributes pins this file to LF, but that only
	# takes effect on re-checkout — and the last field is replacement text that
	# gets written into PHP source, so a stray carriage return would end up in
	# the code itself.
	grep -v -e '^[[:space:]]*#' -e '^[[:space:]]*$' "$INVARIANTS_FILE" | tr -d '\r'
}

# Emit "upstream-text<TAB>fork-text" for each rename, in file order.
read_renames() {
	[ -f "$RENAMES_FILE" ] || die "missing ${RENAMES_FILE}"
	grep -v -e '^[[:space:]]*#' -e '^[[:space:]]*$' "$RENAMES_FILE" | tr -d '\r'
}

# Print $1 with every fork-renames.tsv row applied, the way `patch` would
# rename it. Invariant rows quote upstream's raw text, but once `patch` has
# run, upstream's line sits in the file renamed, and a raw-text match would
# miss it. doctor/patch use this to match a row in either form.
rename_text() {
	RULES="$(read_renames)" TEXT="$1" perl -e '
		my $t = $ENV{TEXT};
		for my $line (grep { length } split /\n/, $ENV{RULES}) {
			my ($f, $r) = split /\t/, $line, 2;
			$t =~ s/\Q$f\E/$r/g;
		}
		print $t;
	'
}

# The renamed form of an invariant row's upstream text, or nothing if that
# adds no second pattern: renaming changed nothing, or renaming alone already
# produces the fork text.
renamed_find() {
	local find="$1" repl="$2" renamed
	renamed="$(rename_text "$find")"
	[ "$renamed" = "$find" ] || [ "$renamed" = "$repl" ] || printf '%s' "$renamed"
}

# Every upstream-derived file the renames apply to. Globs rather than a fixed
# list, so a file a future upstream release adds (or one `merge` restores
# after this fork deleted it) is covered without editing this script.
#
# HOWTO.md is upstream's developer guide. Unlike the text domain, every name
# in the rename list appears there only as an identifier (hook, constant,
# redirect URI), never as a word in a sentence, so rewriting it is safe.
rename_scope_files() {
	git -C "$REPO_ROOT" ls-files -- \
		'HOWTO.md' \
		'openid-connect-generic.php' \
		'includes/openid-connect-generic-*.php' \
		'includes/functions.php' \
		'phpstan.neon.dist' \
		'tests/phpstan-bootstrap.php' \
		'tests/phpunit/bootstrap.php' \
		'tests/phpunit/openid-connect-generic_test.php' \
		'tests/phpunit/includes/openid-connect-generic-*_test.php'
}

# A rename whose output contains any upstream text would be rewritten again on
# the next `patch`, forever - e.g. a class prefix AuthFlowSync_OIDC_ matched by the
# OIDC_ constant row. Checked before applying anything, and by `doctor`.
check_renames_file() {
	local bad=0 find repl other_find
	local all_finds
	all_finds="$(read_renames | cut -f1)"

	while IFS=$'\t' read -r find repl; do
		[ -n "${find:-}" ] || continue
		if [ -z "${repl:-}" ]; then
			warn "fork-renames.tsv: '${find}' has no fork text (missing tab?)"
			bad=1
			continue
		fi
		while IFS= read -r other_find; do
			[ -n "$other_find" ] || continue
			case "$repl" in
				*"$other_find"*)
					warn "fork-renames.tsv: fork text '${repl}' contains upstream text '${other_find}' - patch would not be idempotent"
					bad=1
					;;
			esac
		done <<< "$all_finds"
	done <<< "$(read_renames)"

	return "$bad"
}

# Apply fork-renames.tsv to every upstream-derived file.
apply_renames() {
	check_renames_file || die "fix tools/upstream/fork-renames.tsv first (see above)"

	local renames files f changed=0 before
	renames="$(read_renames)"
	files="$(rename_scope_files)"

	while IFS= read -r f; do
		[ -n "${f:-}" ] || continue
		[ -f "${REPO_ROOT}/${f}" ] || continue
		before="$(git -C "$REPO_ROOT" hash-object -- "$f")"
		# One perl pass per file, rows applied in order. Rows travel through the
		# environment, never through the perl source, so no quoting can break.
		RENAMES="$renames" perl -pi -e '
			BEGIN { @r = map { [ split /\t/, $_, 2 ] } grep { length } split /\n/, $ENV{RENAMES}; }
			for my $p (@r) { s/\Q$p->[0]\E/$p->[1]/g; }
		' "${REPO_ROOT}/${f}"
		if [ "$before" != "$(git -C "$REPO_ROOT" hash-object -- "$f")" ]; then
			info "renamed upstream identifiers in ${f}"
			PATCHED_FILES+=("$f")
			changed=$((changed + 1))
		fi
	done <<< "$files"

	if [ "$changed" -eq 0 ]; then
		info "${C_GREEN}no upstream identifiers left to rename${C_RESET}"
	else
		info "renamed upstream identifiers in ${changed} file(s)"
	fi
}

# Rewrite stdin the way `patch` rewrites a file: this path's invariant rows,
# then the renames, then the text domain. Output goes to stdout.
normalize_stream() {
	local path="$1" rules="" p find repl
	while IFS=$'\t' read -r p find repl; do
		[ "$p" = "$path" ] || continue
		rules+="${find}"$'\t'"${repl}"$'\n'
	done <<< "$(read_invariants)"
	rules+="$(read_renames)"$'\n'
	rules+="${UPSTREAM_TEXT_DOMAIN}"$'\t'"$(fork_text_domain)"

	RULES="$rules" perl -pe '
		BEGIN { @r = map { [ split /\t/, $_, 2 ] } grep { length } split /\n/, $ENV{RULES}; }
		for my $p (@r) { s/\Q$p->[0]\E/$p->[1]/g; }
	'
}

# A merge conflicts wherever upstream edited a line this fork renamed, even
# though the difference is mechanical. Re-merge those files with upstream's
# side and the merge base normalized first, so only real conflicts remain.
# Files still conflicting keep the markers, now around genuine differences.
resolve_mechanical_conflicts() {
	local conflicted scope f tmp resolved=0
	conflicted="$(git -C "$REPO_ROOT" diff --name-only --diff-filter=U)"
	[ -n "$conflicted" ] || return 0
	scope="$(rename_scope_files | sort -u)"
	tmp="$(mktemp -d)"

	while IFS= read -r f; do
		[ -n "${f:-}" ] || continue
		grep -qxF -- "$f" <<< "$scope" || continue
		# All three sides must exist; add/add and delete conflicts stay manual.
		git -C "$REPO_ROOT" show ":1:${f}" 2>/dev/null | normalize_stream "$f" > "${tmp}/base" || continue
		git -C "$REPO_ROOT" show ":2:${f}" > "${tmp}/ours" 2>/dev/null || continue
		git -C "$REPO_ROOT" show ":3:${f}" 2>/dev/null | normalize_stream "$f" > "${tmp}/theirs" || continue
		[ -s "${tmp}/base" ] && [ -s "${tmp}/theirs" ] || continue

		if git merge-file -L fork -L base -L upstream "${tmp}/ours" "${tmp}/base" "${tmp}/theirs"; then
			cp "${tmp}/ours" "${REPO_ROOT}/${f}"
			git -C "$REPO_ROOT" add -- "$f"
			info "resolved ${f}: the conflict was only renamed or re-patched lines"
			resolved=$((resolved + 1))
		else
			cp "${tmp}/ours" "${REPO_ROOT}/${f}"
		fi
	done <<< "$conflicted"

	rm -rf "$tmp"
	[ "$resolved" -eq 0 ] || info "auto-resolved ${resolved} mechanical conflict(s)"
}

# Print (and count) every place an upstream identifier from fork-renames.tsv
# is back in an upstream-derived file. Returns the number of hits.
check_renames() {
	local hits=0 find repl out files
	files="$(rename_scope_files)"
	[ -n "$files" ] || return 0

	while IFS=$'\t' read -r find repl; do
		[ -n "${find:-}" ] || continue
		# shellcheck disable=SC2086
		out="$(cd "$REPO_ROOT" && grep -nF -- "$find" $files 2>/dev/null || true)"
		[ -n "$out" ] || continue
		printf '  %s\n' "${C_BOLD}rename${C_RESET} ${C_RED}${find}${C_RESET} -> ${C_GREEN}${repl}${C_RESET}"
		echo "$out" | head -n 5 | sed 's/^/    /'
		local n
		n="$(echo "$out" | wc -l | tr -d ' ')"
		[ "$n" -le 5 ] || echo "    … and $((n - 5)) more"
		echo
		hits=$((hits + 1))
	done <<< "$(read_renames)"

	return "$hits"
}

# Emit one path per line from pruned-upstream-tooling.txt (comments/blanks stripped).
read_pruned_tooling() {
	[ -f "$PRUNED_TOOLING_FILE" ] || return 0
	grep -v -e '^[[:space:]]*#' -e '^[[:space:]]*$' "$PRUNED_TOOLING_FILE" | tr -d '\r'
}

# Re-remove upstream tooling this fork opted out of; without it a merge
# restores them the moment upstream next touches them (see
# pruned-upstream-tooling.txt). `git rm` so the removal is staged like the
# invariant paths cmd_merge already handles.
prune_unwanted_tooling() {
	local path pruned=0
	while IFS= read -r path; do
		[ -n "${path:-}" ] || continue
		[ -f "${REPO_ROOT}/${path}" ] || continue
		git -C "$REPO_ROOT" rm --quiet -f -- "$path"
		info "removed unwanted upstream file: ${path}"
		pruned=$((pruned + 1))
	done <<< "$(read_pruned_tooling)"

	[ "$pruned" -eq 0 ] || info "pruned ${pruned} unwanted upstream file(s)"
}

# WordPress.org requires every PHP file that runs code to refuse direct
# access ("Allowing direct file access to plugin files"). Upstream's files
# don't, and a guard is an inserted line rather than a substitution, so it
# can't be a fork-invariants.tsv row. `patch` inserts it, `doctor` checks it.
ABSPATH_GUARD="defined( 'ABSPATH' ) || exit;"

# Shipped upstream-derived PHP. Globs, so a file a future release adds is
# covered too. Tests are export-ignored and never shipped.
abspath_scope_files() {
	git -C "$REPO_ROOT" ls-files -- \
		'openid-connect-generic.php' \
		'includes/openid-connect-generic-*.php' \
		'includes/functions.php'
}

# Print each scope file without any ABSPATH check. Any spelling counts
# (functions.php uses the multi-line `if ( ! defined( 'ABSPATH' ) )` form).
missing_abspath_guards() {
	local f
	while IFS= read -r f; do
		[ -n "${f:-}" ] || continue
		grep -qE "defined\([[:space:]]*['\"]ABSPATH['\"][[:space:]]*\)" "${REPO_ROOT}/${f}" || printf '%s\n' "$f"
	done <<< "$(abspath_scope_files)"
}

# Insert ABSPATH_GUARD after the file's first docblock (the file comment, or
# the plugin header in openid-connect-generic.php), or right after `<?php` if
# there is none. Merges rarely touch that spot, so the line stays put; if a
# merge does drop it, this puts it back.
add_abspath_guards() {
	local f added=0
	while IFS= read -r f; do
		[ -n "${f:-}" ] || continue
		GUARD="$ABSPATH_GUARD" perl -0pi -e '
			s{\A(<\?php[^\n]*\n(?:[ \t]*/\*\*.*?\*/[ \t]*\n)?)}{$1\n$ENV{GUARD}\n}s
		' "${REPO_ROOT}/${f}"
		info "${f}: added ${C_GREEN}${ABSPATH_GUARD}${C_RESET}"
		PATCHED_FILES+=("$f")
		added=$((added + 1))
	done <<< "$(missing_abspath_guards)"
	[ "$added" -eq 0 ] || info "added the ABSPATH guard to ${added} file(s)"
}

# The fork's own text domain, read from the plugin header itself rather than
# hardcoded here a second time - if this fork is ever renamed, that one edit
# is all fix_text_domain() and check_text_domain() need to pick it up.
fork_text_domain() {
	local domain
	domain="$(sed -n 's/^ \* Text Domain:[[:space:]]*//p' "${REPO_ROOT}/openid-connect-generic.php" | tr -d '\r' | head -n1)"
	[ -n "$domain" ] || die "could not read the 'Text Domain' header from openid-connect-generic.php"
	printf '%s' "$domain"
}

# Rewrite any leftover upstream text domain to this fork's. Files are found
# with `git grep`, so anything a future merge adds is covered automatically.
#
# Only *.php and *.js, where the literal is code and a blind replace is always
# right. Prose is left alone - it would be turned into nonsense. cmd_doctor
# scans every file type and reports those for a human instead.
fix_text_domain() {
	local domain fixed=0 f
	domain="$(fork_text_domain)"

	local matches
	matches="$(git -C "$REPO_ROOT" grep -l -F -- "$UPSTREAM_TEXT_DOMAIN" -- '*.php' '*.js' ':!vendor/*' 2>/dev/null || true)"

	while IFS= read -r f; do
		[ -n "${f:-}" ] || continue
		FIND="$UPSTREAM_TEXT_DOMAIN" REPL="$domain" perl -pi -e 's/\Q$ENV{FIND}\E/$ENV{REPL}/g' "${REPO_ROOT}/${f}"
		PATCHED_FILES+=("$f")
		fixed=$((fixed + 1))
	done <<< "$matches"

	if [ "$fixed" -eq 0 ]; then
		info "text domain already correct everywhere (no '${UPSTREAM_TEXT_DOMAIN}' left)"
	else
		info "fixed text domain in ${fixed} file(s): '${UPSTREAM_TEXT_DOMAIN}' -> '${domain}'"
	fi
}

# Catches what fix_text_domain()'s plain substring replace cannot: a
# differently-spelled or dynamically-built domain. Needs phpcs (dev
# dependency); warns and skips rather than failing when absent.
check_text_domain() {
	local phpcs="${REPO_ROOT}/vendor/bin/phpcs"
	if [ ! -x "$phpcs" ]; then
		warn "vendor/bin/phpcs not installed (run 'composer install') - skipped the deeper text-domain check"
		warn "fix_text_domain() above only catches the exact literal '${UPSTREAM_TEXT_DOMAIN}' - install phpcs to catch anything else"
		return 0
	fi

	# Scoped to shipped code only: upstream/ holds pristine release copies that
	# legitimately still carry upstream's domain.
	#
	# phpcs selects by sniff, not message code, so the whole WP.I18n sniff runs
	# and csv output is filtered to the one code. csv because full/summary wrap
	# messages across lines, which grep-filtering would mangle.
	local out
	out="$("$phpcs" --standard="${REPO_ROOT}/phpcs.xml.dist" --sniffs=WordPress.WP.I18n --report=csv -q \
		"${REPO_ROOT}/openid-connect-generic.php" "${REPO_ROOT}/includes" 2>&1)" || true

	local mismatches
	mismatches="$(echo "$out" | grep -F ',WordPress.WP.I18n.TextDomainMismatch,' \
		| awk -F',' '{ gsub(/^"|"$/, "", $1); gsub(/^"|"$/, "", $5); print "  " $1 ":" $2 ":" $3 "  " $5 }' || true)"

	if [ -z "$mismatches" ]; then
		info "${C_GREEN}no other text-domain mismatches found${C_RESET}"
		return 0
	fi

	echo
	warn "phpcs found text-domain mismatches fix_text_domain() did not fix:"
	echo
	echo "$mismatches" | sed 's/^/    /'
	echo
	warn "this usually means upstream started using a text domain string this script"
	warn "does not know about (i.e. not '${UPSTREAM_TEXT_DOMAIN}') - inspect the lines"
	warn "above and, if so, update UPSTREAM_TEXT_DOMAIN in $0 (or its fix, if the"
	warn "pattern is not a plain literal anymore) and re-run 'patch'"
	return 1
}

cmd_doctor() {
	local violations=0 checked=0 path find repl

	while IFS=$'\t' read -r path find repl; do
		[ -n "${path:-}" ] || continue
		checked=$((checked + 1))
		if [ ! -f "${REPO_ROOT}/${path}" ]; then
			warn "invariant target missing: ${path}"
			violations=$((violations + 1))
			continue
		fi
		local hit="" alt
		alt="$(renamed_find "$find" "$repl")"
		if grep -qF -- "$find" "${REPO_ROOT}/${path}"; then
			hit="$find"
		elif [ -n "$alt" ] && grep -qF -- "$alt" "${REPO_ROOT}/${path}"; then
			hit="$alt"
		fi
		if [ -n "$hit" ]; then
			if [ "$violations" -eq 0 ]; then
				echo
				echo "${C_RED}${C_BOLD}Fork invariants violated${C_RESET} - upstream code came back:"
				echo
			fi
			printf '  %s\n' "${C_BOLD}${path}${C_RESET}"
			printf '    found upstream: %s\n' "${C_RED}${hit}${C_RESET}"
			printf '    expected fork:  %s\n' "${C_GREEN}${repl}${C_RESET}"
			grep -nF -- "$hit" "${REPO_ROOT}/${path}" | sed 's/^/    line /'
			echo
			violations=$((violations + 1))
		fi
	done <<< "$(read_invariants)"

	# Checked here, not only in `verify`: `doctor` is what CI runs (upstream.yml
	# and release.yml) and `verify` is not run there at all. Plain `git grep`
	# rather than the phpcs sniff, so it works without dev dependencies.
	#
	# Every tracked file type, so future upstream additions are covered. The two
	# exclusions legitimately hold the literal: .gitignore (a plugin directory
	# name) and this script (its own constant).
	local domain_files
	domain_files="$(git -C "$REPO_ROOT" grep -l -F -- "$UPSTREAM_TEXT_DOMAIN" -- \
		':!vendor/*' ':!.gitignore' ':!tools/upstream/upstream.sh' 2>/dev/null || true)"
	if [ -n "$domain_files" ]; then
		if [ "$violations" -eq 0 ]; then
			echo
			echo "${C_RED}${C_BOLD}Fork invariants violated${C_RESET} - upstream code came back:"
			echo
		fi
		printf '  %s\n' "${C_BOLD}text domain${C_RESET}"
		printf '    found upstream: %s\n' "${C_RED}${UPSTREAM_TEXT_DOMAIN}${C_RESET}"
		printf '    expected fork:  %s\n' "${C_GREEN}$(fork_text_domain)${C_RESET}"

		# Say which of these `patch` will actually fix. Without this the two
		# commands contradict each other: doctor reports the file as broken,
		# then patch says "already correct everywhere" because the file is
		# outside its *.php/*.js scope, and the discrepancy reads like a bug
		# rather than the deliberate "prose needs a human" split that it is.
		local df manual=""
		while IFS= read -r df; do
			[ -n "${df:-}" ] || continue
			case "$df" in
				*.php|*.js) printf '    %s\n' "$df" ;;
				*)
					printf '    %s %s\n' "$df" "${C_YELLOW}<- patch will NOT touch this${C_RESET}"
					manual=1
					;;
			esac
		done <<< "$domain_files"

		if [ -n "$manual" ]; then
			echo "    ${C_YELLOW}patch only rewrites *.php and *.js. Edit the file(s) marked"
			echo "    above by hand - a blind substitution in prose makes it wrong.${C_RESET}"
		fi
		echo
		violations=$((violations + 1))
		checked=$((checked + 1))
	else
		checked=$((checked + 1))
	fi

	# WordPress.org's automated plugin check rejects heredoc/nowdoc syntax
	# (PluginCheck.CodeAnalysis.Heredoc.NotAllowed). Upstream uses it, and a
	# multi-line construct cannot be a fork-invariants.tsv row, so it is caught
	# here and rewritten by hand. Not fixed by `patch`.
	local heredocs
	heredocs="$(git -C "$REPO_ROOT" grep -n -E -- '<<<[[:space:]]*['"'"'"]?[A-Za-z_]' -- \
		'openid-connect-generic.php' 'includes/*.php' 2>/dev/null || true)"
	checked=$((checked + 1))
	if [ -n "$heredocs" ]; then
		if [ "$violations" -eq 0 ]; then
			echo
			echo "${C_RED}${C_BOLD}Fork invariants violated${C_RESET} - upstream code came back:"
			echo
		fi
		printf '  %s\n' "${C_BOLD}heredoc syntax${C_RESET} (rejected by the WordPress.org plugin check)"
		echo "$heredocs" | sed 's/^/    /'
		echo "    ${C_YELLOW}patch will NOT fix this - rewrite as sprintf()/plain strings by hand${C_RESET}"
		echo
		violations=$((violations + 1))
	fi

	# The WordPress.org review rejects literal <script>/<style> tags in PHP:
	# scripts and styles must be enqueued (wp_enqueue_*, wp_add_inline_*, or
	# wp_print_inline_script_tag() where enqueueing is too late). Upstream's
	# remove_login_form() printed one; like the heredoc, a multi-line construct
	# is caught here and rewritten by hand. Comments count too - the scan is
	# textual, so don't write the tags out in comments either.
	local inline_tags
	inline_tags="$(git -C "$REPO_ROOT" grep -n -E -- '<(script|style)\b' -- \
		'openid-connect-generic.php' 'includes/*.php' 2>/dev/null || true)"
	checked=$((checked + 1))
	if [ -n "$inline_tags" ]; then
		if [ "$violations" -eq 0 ]; then
			echo
			echo "${C_RED}${C_BOLD}Fork invariants violated${C_RESET} - upstream code came back:"
			echo
		fi
		printf '  %s\n' "${C_BOLD}inline script/style tag${C_RESET} (rejected by the WordPress.org review)"
		echo "$inline_tags" | sed 's/^/    /'
		echo "    ${C_YELLOW}patch will NOT fix this - enqueue it, or use wp_print_inline_script_tag()${C_RESET}"
		echo
		violations=$((violations + 1))
	fi

	# Direct-access guard, see ABSPATH_GUARD.
	local unguarded
	unguarded="$(missing_abspath_guards)"
	checked=$((checked + 1))
	if [ -n "$unguarded" ]; then
		if [ "$violations" -eq 0 ]; then
			echo
			echo "${C_RED}${C_BOLD}Fork invariants violated${C_RESET} - upstream code came back:"
			echo
		fi
		printf '  %s\n' "${C_BOLD}no ABSPATH guard${C_RESET} (required by the WordPress.org review)"
		echo "$unguarded" | sed 's/^/    /'
		echo
		violations=$((violations + 1))
	fi

	# phpcs.xml.dist's WordPress.WP.I18n text_domain must equal the plugin
	# header, or check_text_domain() flags every correct call as a mismatch.
	# This fork's own workflows are named ci-*.yml. Anything else under
	# .github/workflows came from upstream (merge restores or adds it) and
	# would run in this fork's repository, with its secrets: upstream's
	# release workflow uses the same SVN_USERNAME/SVN_PASSWORD names.
	local foreign_workflows
	foreign_workflows="$(git -C "$REPO_ROOT" ls-files -- '.github/workflows/*' | grep -v '^\.github/workflows/ci-[^/]*\.yml$' || true)"
	checked=$((checked + 1))
	if [ -n "$foreign_workflows" ]; then
		if [ "$violations" -eq 0 ]; then
			echo
			echo "${C_RED}${C_BOLD}Fork invariants violated${C_RESET} - upstream code came back:"
			echo
		fi
		printf '  %s
' "${C_BOLD}workflow not owned by this fork${C_RESET} (would run here, with this repository's secrets)"
		echo "$foreign_workflows" | sed 's/^/    /'
		echo "    ${C_YELLOW}add it to tools/upstream/pruned-upstream-tooling.txt and run patch, or rename a fork workflow to ci-*.yml${C_RESET}"
		echo
		violations=$((violations + 1))
	fi

	local header_domain phpcs_domain
	header_domain="$(fork_text_domain)"
	phpcs_domain="$(sed -n '/WordPress.WP.I18n/,/<\/rule>/s/.*<element value="\([^"]*\)".*/\1/p' \
		"${REPO_ROOT}/phpcs.xml.dist" | tr -d '\r' | head -n1)"
	checked=$((checked + 1))
	if [ "$phpcs_domain" != "$header_domain" ]; then
		if [ "$violations" -eq 0 ]; then
			echo
			echo "${C_RED}${C_BOLD}Fork invariants violated${C_RESET} - upstream code came back:"
			echo
		fi
		printf '  %s\n' "${C_BOLD}phpcs.xml.dist text domain${C_RESET}"
		printf '    found:    %s\n' "${C_RED}${phpcs_domain:-<none>}${C_RESET}"
		printf '    expected: %s\n' "${C_GREEN}${header_domain}${C_RESET} (Text Domain header in openid-connect-generic.php)"
		echo "    ${C_YELLOW}patch will NOT fix this - edit phpcs.xml.dist by hand${C_RESET}"
		echo
		violations=$((violations + 1))
	fi

	# Renames: a name upstream shares with a real OpenID Connect Generic
	# install. One row counts as one invariant, however many lines it hits.
	local rename_rows rename_hits=0
	rename_rows="$(read_renames | grep -c . || true)"
	if ! check_renames_file; then
		violations=$((violations + 1))
	fi
	checked=$((checked + 1))

	local rename_out
	rename_out="$(check_renames)" || rename_hits=$?
	checked=$((checked + rename_rows))
	if [ "$rename_hits" -gt 0 ]; then
		if [ "$violations" -eq 0 ]; then
			echo
			echo "${C_RED}${C_BOLD}Fork invariants violated${C_RESET} - upstream code came back:"
			echo
		fi
		echo "$rename_out"
		echo "    ${C_YELLOW}these names collide with a real OpenID Connect Generic install${C_RESET}"
		echo
		violations=$((violations + rename_hits))
	fi

	if [ "$violations" -gt 0 ]; then
		echo "  ${violations} of ${checked} invariants broken."
		echo "  Fix automatically:  ${C_BOLD}$0 patch${C_RESET}"
		echo
		return 1
	fi

	info "${C_GREEN}all ${checked} fork invariants hold${C_RESET} (text domain and ${rename_rows} renames included)"
}

cmd_patch() {
	local applied=0 path find repl

	while IFS=$'\t' read -r path find repl; do
		[ -n "${path:-}" ] || continue
		[ -f "${REPO_ROOT}/${path}" ] || { warn "skipping missing ${path}"; continue; }
		local pattern alt
		alt="$(renamed_find "$find" "$repl")"
		for pattern in "$find" "$alt"; do
			[ -n "$pattern" ] || continue
			if grep -qF -- "$pattern" "${REPO_ROOT}/${path}"; then
				FIND="$pattern" REPL="$repl" perl -pi -e 's/\Q$ENV{FIND}\E/$ENV{REPL}/g' "${REPO_ROOT}/${path}"
				info "${path}: ${C_YELLOW}${pattern}${C_RESET} -> ${C_GREEN}${repl}${C_RESET}"
				PATCHED_FILES+=("$path")
				applied=$((applied + 1))
			fi
		done
	done <<< "$(read_invariants)"

	if [ "$applied" -eq 0 ]; then
		info "${C_GREEN}nothing to patch - all invariants already hold${C_RESET}"
	else
		info "re-applied ${applied} fork invariant(s)"
	fi

	# After the invariants, not before: several invariant rows quote upstream
	# text that contains a name the renames would change (the settings page
	# slug), so renaming first would stop those rows from ever matching.
	apply_renames
	prune_unwanted_tooling
	fix_text_domain
	add_abspath_guards
}

# Load a pristine copy of the upstream release we are based on next to this
# fork, in one PHP process, the way a site running both plugins does. `doctor`
# proves the old names are gone from upstream-derived files; this also covers
# the Hitobito files and anything the rename list does not know about yet.
check_coexistence() {
	local php_run="$1" base ref

	base="$(current_base)"
	if [ -n "$base" ] && git rev-parse --verify --quiet "$(upstream_ref "$base")^{commit}" >/dev/null; then
		ref="$(upstream_ref "$base")"
	elif ensure_vendor_branch >/dev/null 2>&1; then
		# The vendor branch tip is the pristine release this fork is based on.
		ref="refs/heads/${VENDOR_BRANCH}"
	else
		warn "no pristine upstream copy available (no upstream tags, no ${VENDOR_BRANCH} branch) - skipped"
		warn "run '$0 fetch' to enable this check"
		return 0
	fi

	rm -rf "$PRISTINE_DIR"
	mkdir -p "${PRISTINE_DIR}/vendor"
	git -C "$REPO_ROOT" archive "$ref" -- openid-connect-generic.php includes | tar -x -C "$PRISTINE_DIR"

	# Upstream's release zip ships a Composer autoloader that is not in git.
	# This stands in for it; the composer-level clash is checked in verify.php.
	cat > "${PRISTINE_DIR}/vendor/autoload.php" <<'EOF'
<?php
// Written by upstream.sh verify: stands in for the release's Composer autoloader.
spl_autoload_register(
	function ( $class ) {
		if ( 0 !== strpos( $class, 'OpenID_Connect_Generic_' ) ) {
			return;
		}
		$file = dirname( __DIR__ ) . '/includes/' . strtolower( str_replace( '_', '-', $class ) ) . '.php';
		if ( file_exists( $file ) ) {
			require_once $file;
		}
	}
);
EOF

	local out status=0
	out="$(MSYS_NO_PATHCONV=1 $php_run tools/upstream/verify.php --coexist "tools/upstream/.pristine" 2>&1)" || status=$?
	rm -rf "$PRISTINE_DIR"

	echo "$out" | sed 's/^/  /'
	if [ "$status" -ne 0 ]; then
		echo "  ${C_RED}FAIL${C_RESET} this fork cannot be active next to OpenID Connect Generic ${base}"
		echo "      add the name to tools/upstream/fork-renames.tsv and run '$0 patch'"
		return 1
	fi
}

# Checks that need PHP itself: `doctor` only compares text, and text stayed
# green through three separate fatals after the 3.11.3 merge. Uses a local php
# or a throwaway container. Needs no dev dependencies, database or WordPress
# install; the fourth check uses phpcs only if it happens to be there.
cmd_verify() {
	local php_run
	if command -v php >/dev/null 2>&1; then
		php_run="php"
		info "using local php ($(php -r 'echo PHP_VERSION;' 2>/dev/null))"
	elif command -v docker >/dev/null 2>&1 && docker info >/dev/null 2>&1; then
		php_run="docker run --rm -v ${REPO_ROOT}:/app -w /app php:8.1-cli-alpine php"
		info "no local php; using docker (php:8.1-cli-alpine)"
	else
		warn "neither php nor a running docker daemon is available - skipping"
		warn "this is the check that catches upstream API changes; do not skip it before releasing"
		return 0
	fi

	local rc=0

	echo
	info "1/5 syntax"
	local f
	for f in "${REPO_ROOT}/openid-connect-generic.php" "${REPO_ROOT}"/includes/*.php; do
		local rel="${f#$REPO_ROOT/}"
		if ! MSYS_NO_PATHCONV=1 $php_run -l "$rel" >/dev/null 2>&1; then
			echo "  ${C_RED}FAIL${C_RESET} ${rel}"
			MSYS_NO_PATHCONV=1 $php_run -l "$rel" 2>&1 | sed 's/^/      /'
			rc=1
		fi
	done
	[ "$rc" -eq 0 ] && echo "  ${C_GREEN}all files parse${C_RESET}"

	# The runtime dependency tree is committed so a checkout or release zip
	# needs no build step. A stray `vendor/` line in .gitignore silently undoes
	# that, and the symptom only shows up on someone else's install.
	info "2/5 runtime dependencies are committed, not just present locally"
	local tracked_vendor
	tracked_vendor="$(git -C "$REPO_ROOT" ls-files vendor/ | wc -l | tr -d ' ')"
	if [ "$tracked_vendor" -lt 5 ]; then
		echo "  ${C_RED}FAIL${C_RESET} only ${tracked_vendor} file(s) under vendor/ are tracked by git"
		echo "      a fresh clone would have no autoloader and every login would fail"
		echo "      check .gitignore for a rule excluding the vendor directory itself"
		rc=1
	else
		echo "  ${C_GREEN}${tracked_vendor} files tracked${C_RESET}"
	fi

	info "3/5 class declarations, overrides and runtime dependencies"
	if MSYS_NO_PATHCONV=1 $php_run tools/upstream/verify.php 2>&1 | sed 's/^/  /'; then
		:
	else
		rc=1
	fi

	info "4/5 text domain"
	check_text_domain || rc=1

	info "5/5 coexistence with a real OpenID Connect Generic install"
	check_coexistence "$php_run" || rc=1

	echo
	if [ "$rc" -ne 0 ]; then
		die "verification failed - see above"
	fi
	info "${C_GREEN}verify passed${C_RESET}"
}

# Regenerate fork-invariants.tsv from the fork's actual delta against its base,
# so the file cannot drift out of date as the fork evolves.
cmd_learn() {
	local base paths
	base="$(current_base)"
	[ -n "$base" ] || die "no base version recorded. Run '$0 init <version>' first."
	require_upstream_version "$base"
	paths="$(tracked_upstream_paths)"

	info "deriving invariants from the delta against upstream ${base}"

	# shellcheck disable=SC2086
	git diff -U0 --no-color "$(upstream_ref "$base")" HEAD -- $paths \
		| awk '
			/^\+\+\+ b\// { path = substr($0, 7); next }
			/^-/ && !/^---/ { old = substr($0, 2); next }
			/^\+/ && !/^\+\+\+/ {
				new = substr($0, 2)
				if (old == "") next
				o = old; n = new
				gsub(/^[ \t]+|[ \t]+$/, "", o)
				gsub(/^[ \t]+|[ \t]+$/, "", n)
				# Only the two mechanical rewrites we care about.
				probe = o
				sub(/^private /, "protected ", probe)
				if (probe == n && o ~ /^private /) { print path "\t" o "\t" n; old = ""; next }
				probe = o
				gsub(/new self\(/, "new static(", probe)
				gsub(/self::/, "static::", probe)
				if (probe == n) { print path "\t" o "\t" n }
				old = ""
			}
		' | sort -u | sed 's/  */ /g'

	echo
	warn "review the list above, then merge it into ${INVARIANTS_FILE} by hand"
	warn "(printed rather than written so a bad diff can never silently rewrite the file)"
}

# One-time setup: create the vendor branch at the release this fork was
# branched from, and record it as an ancestor of the current branch without
# changing a single file (merge strategy 'ours' keeps our tree verbatim).
# That graft is what makes every future `merge` a proper 3-way merge.
cmd_init() {
	local version="${1:-}"
	[ -n "$version" ] || die "usage: $0 init <version>   (the release this fork was branched from)"

	fetch_upstream
	require_upstream_version "$version"

	# No clean-worktree check on purpose: the graft below is `git merge -s ours`,
	# whose tree is identical to HEAD, so uncommitted work is untouched. On
	# Windows the CRLF cache made "is it clean?" answer inconsistently and
	# blocked setup for nothing. `merge` still checks - it actually commits.

	local commit
	commit="$(vendor_commit "$version")"
	info "vendor branch '${VENDOR_BRANCH}' at upstream ${version} (${commit:0:8})"

	if git merge-base --is-ancestor "$commit" HEAD 2>/dev/null; then
		info "already recorded as an ancestor of $(git rev-parse --abbrev-ref HEAD) - nothing to do"
	else
		info "recording it as merge base of $(git rev-parse --abbrev-ref HEAD) (tree unchanged)"
		git merge -s ours --allow-unrelated-histories --no-edit "$commit" \
			-m "Record upstream ${version} as merge base for future upstream syncs

Empty-tree merge: keeps this branch's content byte for byte. Its only
purpose is to give git a common ancestor with the ${VENDOR_BRANCH} branch,
so future upstream releases can be merged with a real 3-way merge.

See UPGRADING.md."
	fi

	# Only rewrite when the value actually changes: an unconditional write
	# leaves the file looking modified on Windows checkouts and then blocks
	# the very next command on its clean-worktree check.
	mkdir -p "$(dirname "$VERSION_FILE")"
	if [ "$(current_base)" != "$version" ]; then
		echo "$version" > "$VERSION_FILE"
		info "recorded base version ${version} in tools/upstream/UPSTREAM_VERSION"
		echo
		info "${C_GREEN}ready${C_RESET} - commit the UPSTREAM_VERSION file, then run '$0 status'"
	else
		info "base version ${version} already recorded"
		echo
		info "${C_GREEN}ready${C_RESET} - run '$0 status'"
	fi
}

# Advance the vendor branch to a release without merging it.
cmd_prepare() {
	local version="${1:-}"
	[ -n "$version" ] || die "usage: $0 prepare <version>"
	fetch_upstream
	require_upstream_version "$version"
	ensure_vendor_branch || die "no vendor branch here or on origin. Run '$0 init <base-version>' first."

	local commit
	commit="$(vendor_commit "$version")"
	info "vendor branch '${VENDOR_BRANCH}' now at upstream ${version} (${commit:0:8})"
}

# The actual upgrade: 3-way merge upstream's delta into the current branch.
cmd_merge() {
	local version="${1:-}"
	local base branch
	base="$(current_base)"
	[ -n "$base" ] || die "no base version recorded. Run '$0 init <version>' first."
	[ -n "$version" ] || { fetch_upstream; version="$(latest_upstream_version)"; }

	# Any merge already in progress must be dealt with first — that one git
	# does answer reliably.
	if [ -e "$(git rev-parse --git-path MERGE_HEAD)" ]; then
		die "a merge is already in progress. Finish it, or run 'git merge --abort'."
	fi

	ensure_vendor_branch || die "no vendor branch here or on origin. Run '$0 init <base-version>' first."
	fetch_upstream
	require_upstream_version "$version"

	if [ "$version" = "$base" ]; then
		info "already based on upstream ${version} - nothing to merge"
		return 0
	fi

	branch="$(git rev-parse --abbrev-ref HEAD)"
	info "merging upstream ${base} -> ${version} into ${branch}"

	local commit
	commit="$(vendor_commit "$version")"

	# Settle the index with *this* git binary before merging. A different git
	# (Git for Windows vs MSYS2) may have written stat data this one distrusts,
	# leaving files that only differ by CRLF looking modified — enough for git
	# to refuse the merge outright.
	git status --porcelain >/dev/null 2>&1 || true

	set +e
	local merge_out merge_rc
	merge_out="$(git merge --no-ff --no-commit "$commit" 2>&1)"
	merge_rc=$?
	set -e

	# Three outcomes that must not be confused:
	#   rc=0,  MERGE_HEAD present -> merged cleanly
	#   rc!=0, MERGE_HEAD present -> merged with conflicts
	#   rc!=0, MERGE_HEAD absent  -> git REFUSED; nothing happened
	# Treating the third as success once committed a version bump for a merge
	# that never ran. A refusal may be stale index data (see note above), so
	# refresh and retry once.
	if [ ! -e "$(git rev-parse --git-path MERGE_HEAD)" ] && [ "$merge_rc" -ne 0 ] \
		&& echo "$merge_out" | grep -q "would be overwritten by merge"; then
		warn "git reported local changes; refreshing the index and retrying once"
		git update-index -q --refresh >/dev/null 2>&1 || true
		git status --porcelain >/dev/null 2>&1 || true

		set +e
		merge_out="$(git merge --no-ff --no-commit "$commit" 2>&1)"
		merge_rc=$?
		set -e
	fi

	if [ ! -e "$(git rev-parse --git-path MERGE_HEAD)" ]; then
		if [ "$merge_rc" -eq 0 ]; then
			info "nothing to merge - already contains upstream ${version}"
			return 0
		fi
		echo >&2
		echo "$merge_out" >&2
		echo >&2
		echo "  If the files listed show no real change (\`git diff\` is empty for" >&2
		echo "  them), the index was written by a different git binary. Fix with:" >&2
		echo "    git add --renormalize . && git checkout -- ." >&2
		echo >&2
		die "git refused to start the merge (output above). Nothing was changed."
	fi

	# Upstream touched a file this fork had deleted (its CI config, test suite,
	# build scaffolding). We keep those rather than re-deleting them on every
	# release, so take upstream's version and move on.
	local restored
	restored="$(git status --porcelain | sed -n 's/^DU //p')"
	if [ -n "$restored" ]; then
		while read -r p; do
			[ -n "$p" ] || continue
			git checkout --quiet "$commit" -- "$p"
			git add -- "$p"
		done <<< "$restored"
		info "restored $(echo "$restored" | wc -l | tr -d ' ') upstream file(s) this fork had dropped:"
		echo "$restored" | sed 's/^/    /'
	fi

	resolve_mechanical_conflicts

	local remaining
	remaining="$(git diff --name-only --diff-filter=U)"

	if [ -n "$remaining" ]; then
		echo
		warn "merge stopped with conflicts - resolve these by hand:"
		echo
		echo "$remaining" | sed 's/^/    /'
		echo
		echo "  Keep the Hitobito changes, take upstream's new code. Reference copies:"
		echo "    git show ${TAG_NS}/${base}:<path>      # what we forked from"
		echo "    git show ${TAG_NS}/${version}:<path>   # what upstream ships now"
		echo
		echo "  Then finish with:"
		echo "    bash tools/upstream/upstream.sh patch     # re-apply private->protected"
		echo "    bash tools/upstream/upstream.sh doctor    # textual invariants"
		echo "    bash tools/upstream/upstream.sh verify    # PHP-level: the one that catches API changes"
		echo "    echo ${version} > tools/upstream/UPSTREAM_VERSION"
		echo "    git add -A && git commit"
		echo
		echo "  To bail out:  git merge --abort"
		echo
		return 1
	fi

	# No conflicts left — but a clean merge is exactly how the private/protected
	# edits get silently reverted, so re-apply and verify before committing.
	echo
	cmd_patch

	# Stage only what we touched. `git add -A` would sweep any unrelated local
	# edit into the merge commit, and on this platform we cannot reliably tell
	# whether such edits exist (see the note above require_clean_worktree's
	# removal). The merge result itself is already in the index.
	#
	# PATCHED_FILES, not the invariant paths: renames also rewrite upstream's
	# test files and any file new in a release, which no invariant row names -
	# staging only the invariant paths would commit those with upstream's names
	# and leave the renamed version behind as an uncommitted change.
	local patched
	for patched in "${PATCHED_FILES[@]}"; do
		[ -f "${REPO_ROOT}/${patched}" ] || continue
		git add -- "${REPO_ROOT}/${patched}"
	done

	if ! cmd_doctor; then
		die "fork invariants still broken after patching - resolve by hand, then 'git commit'"
	fi

	echo "$version" > "$VERSION_FILE"
	git add "$VERSION_FILE"
	git commit --no-edit --quiet -m "Merge upstream openid-connect-generic ${version}

Brings in upstream's changes from ${base} to ${version} via the
${VENDOR_BRANCH} vendor branch. Fork invariants re-applied and verified
with tools/upstream/upstream.sh. See UPGRADING.md."

	# Belt and braces: a commit claiming to be a merge must actually have two
	# parents. If it does not, something went wrong upstream of here and the
	# message would be a lie.
	if [ "$(git log -1 --format='%P' | wc -w | tr -d ' ')" -lt 2 ]; then
		die "the commit just created is not a merge commit - please inspect 'git show HEAD'"
	fi

	echo
	info "${C_GREEN}merged cleanly${C_RESET} - now at upstream ${version}"

	# Run the PHP-level checks after committing rather than before. A merge that
	# changes composer.json legitimately needs `composer install` before verify
	# can pass, so a failure here means "there is follow-up work", not "the
	# merge was wrong" — blocking the commit would be the wrong call.
	echo
	if ( cmd_verify ); then
		info "next: test an actual login; runtime behaviour is still unverified"
	else
		echo
		warn "the merge is committed, but the checks above must be resolved before this works"
		warn "re-run with: bash tools/upstream/upstream.sh verify"
	fi
}

# Share the vendor branch so every clone computes the same merge base.
cmd_push() {
	ensure_vendor_branch || die "no vendor branch here or on origin. Run '$0 init <base-version>' first."
	info "pushing '${VENDOR_BRANCH}' and vendor tags to origin"

	# On Windows this often fails with "Permission denied (publickey)" even
	# though pushing from PowerShell works. Two different SSH clients: git run
	# from MSYS bash uses /usr/bin/ssh, which cannot reach the Windows
	# ssh-agent service where the key actually lives. Setting core.sshCommand
	# to the Windows ssh.exe is not a reliable fix either — MSYS rewrites the
	# path on its way into git config, and the result is not executable from
	# every bash install. So detect it and hand over the equivalent commands.
	if ! git push origin "refs/heads/${VENDOR_BRANCH}:refs/heads/${VENDOR_BRANCH}"; then
		echo >&2
		warn "push failed. If that was an SSH key error, your key is loaded in the"
		warn "Windows ssh-agent, which this shell's ssh cannot see. Run these in"
		warn "PowerShell instead:"
		echo >&2
		echo "    git push origin refs/heads/${VENDOR_BRANCH}:refs/heads/${VENDOR_BRANCH}" >&2
		echo "    git push origin \"refs/tags/${VENDOR_TAG_PREFIX}/*\"" >&2
		echo >&2
		return 1
	fi

	git push origin "refs/tags/${VENDOR_TAG_PREFIX}/*"
	info "${C_GREEN}pushed${C_RESET}"
}

cmd_help() {
	cat <<EOF
${C_BOLD}Upstream sync helper${C_RESET}  -  keeps this fork in step with
oidc-wp/openid-connect-generic without hand-diffing release zips.

  ${C_BOLD}bash tools/upstream/upstream.sh <command>${C_RESET}

${C_BOLD}Everyday use${C_RESET}
  status              where we are, what is available, what to do next
  fetch               refresh the list of upstream releases
  list                all upstream releases, current base highlighted
  preview [version]   what upstream changed between our base and <version>
  delta               what this fork changed on top of its base
  merge [version]     3-way merge upstream's changes in (defaults to latest)

${C_BOLD}Fork invariants${C_RESET}  (private->protected / self->static edits, and the
                  renames that let this fork run next to OpenID Connect Generic)
  doctor              fail if upstream's version of those lines or names came back
  verify              load the PHP: syntax, overrides, runtime deps, text domain,
                      and coexistence with a pristine upstream release
  patch               re-apply them and fork-renames.tsv, re-remove
                      pruned-upstream-tooling.txt, and rewrite upstream's text
                      domain back to this fork's
  learn               re-derive the invariant list from the current delta

${C_BOLD}Getting told about new releases${C_RESET}
  install-hooks       nudge after 'git pull' / checkout, max once a day
  uninstall-hooks     remove them again
  notify              the check itself; silent unless there is news

${C_BOLD}Setup / maintenance${C_RESET}
  init <version>      one-time: seed the vendor branch at the release this
                      fork was branched from (does not alter any file)
  prepare <version>   advance the vendor branch without merging
  push                publish the vendor branch + tags to origin
  check               CI mode: exit 1 and print key=value when behind

See UPGRADING.md for the full workflow.
EOF
}

# ── dispatch ────────────────────────────────────────────────────────────────

main() {
	local cmd="${1:-status}"
	shift || true
	case "$cmd" in
		fetch)   cmd_fetch "$@" ;;
		list)    cmd_list "$@" ;;
		status)  cmd_status "$@" ;;
		check)   cmd_check "$@" ;;
		preview) cmd_preview "$@" ;;
		delta)   cmd_delta "$@" ;;
		notify)  cmd_notify "$@" ;;
		install-hooks)   cmd_install_hooks "$@" ;;
		uninstall-hooks) cmd_uninstall_hooks "$@" ;;
		doctor)  cmd_doctor "$@" ;;
		verify)  cmd_verify "$@" ;;
		patch)   cmd_patch "$@" ;;
		learn)   cmd_learn "$@" ;;
		init)    cmd_init "$@" ;;
		prepare) cmd_prepare "$@" ;;
		merge)   cmd_merge "$@" ;;
		push)    cmd_push "$@" ;;
		help|-h|--help) cmd_help ;;
		*) die "unknown command '${cmd}'. Run '$0 help'." ;;
	esac
}

main "$@"
