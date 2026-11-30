#!/usr/bin/env python3
"""Refuse a release version that is not newer than every release tag so far.

    check-version-order.py <version> [tag ...]    tags default to `git tag -l 'v*'`
    check-version-order.py --self-test

Versions: X.Y.Z or X.Y.Z-(alpha|beta|rc).N, the scheme check-version enforces.
A pre-release sorts before its release (1.3.0-rc.1 < 1.3.0), like PHP's
version_compare(). Tags of other shapes (and the tag being released) are ignored.
Exit 1 with a GitHub ::error:: line if <version> is not the newest, or, when
GITHUB_EVENT_NAME=push, if the tag v<version> itself is missing (no tags fetched).
Used by .github/workflows/ci-release.yml (check-version).
"""
import os
import re
import subprocess
import sys

PATTERN = re.compile(r"^(\d+)\.(\d+)\.(\d+)(?:-(alpha|beta|rc)\.(\d+))?$")
STAGES = {"alpha": 0, "beta": 1, "rc": 2}


def key(version):
    m = PATTERN.match(version)
    if not m:
        return None
    major, minor, patch, stage, n = m.groups()
    # A release (no suffix) sorts after all of its pre-releases.
    pre = (STAGES[stage], int(n)) if stage else (3, 0)
    return (int(major), int(minor), int(patch)) + pre


def newest_conflict(version, tags):
    """Return the existing tag that is >= version, or None."""
    new = key(version)
    if new is None:
        raise ValueError(f"not a release version: {version}")
    worst = None
    for tag in release_tags(tags):
        if tag[1:] == version:
            continue  # the tag being released
        old = key(tag[1:])
        if old >= new and (worst is None or old > key(worst[1:])):
            worst = tag
    return worst


def release_tags(tags):
    """Only v<version> tags; vendor/*, upstream's bare 3.11.5 etc. are not ours."""
    return [t for t in tags if t.startswith("v") and key(t[1:]) is not None]


def self_test():
    cases = [
        # (version, existing tags, ok?)
        ("1.2.3", ["v1.3.2"], False),          # lower than an existing release
        ("1.3.2", ["v1.3.2"], True),           # the tag itself is ignored
        ("1.3.3", ["v1.3.2", "v0.9.0"], True),
        ("1.3.2-rc.1", ["v1.3.2"], False),     # pre-release of a version already out
        ("1.4.0-rc.1", ["v1.3.2"], True),
        ("1.4.0", ["v1.4.0-rc.2"], True),      # release after its pre-releases
        ("1.4.0-rc.1", ["v1.4.0-rc.2"], False),
        ("1.4.0-rc.1", ["v1.4.0-beta.3"], True),
        ("1.4.0-beta.1", ["v1.4.0-alpha.9"], True),
        ("0.10.0", ["v0.9.0"], True),          # numeric, not string, comparison
        ("0.9.1", ["v0.10.0"], False),
        ("1.0.0", ["vendor/3.11.5", "3.11.5", "v2.0"], True),  # other tag shapes ignored
        ("0.3.0", [], True),
    ]
    failed = 0
    for version, tags, ok in cases:
        got = newest_conflict(version, tags) is None
        if got != ok:
            failed += 1
            print(f"FAIL {version} after {tags}: expected {'ok' if ok else 'refused'}")
    print(f"check-version-order self-test: {len(cases) - failed}/{len(cases)} passed")
    return 1 if failed else 0


def main(argv):
    if argv[1:] == ["--self-test"]:
        return self_test()
    if len(argv) < 2:
        print(__doc__.strip(), file=sys.stderr)
        return 2
    version = argv[1]
    tags = argv[2:] or subprocess.run(
        ["git", "tag", "-l", "v*"], check=True, capture_output=True, text=True
    ).stdout.split()
    # On a tag push the tag being released must be in the list; if it isn't,
    # the checkout fetched no tags (fetch-depth) and the check would pass blind.
    if os.environ.get("GITHUB_EVENT_NAME") == "push" and f"v{version}" not in tags:
        print(f"::error::tag v{version} not found among the fetched tags; "
              "check-version needs the full history (fetch-depth: 0)")
        return 1
    conflict = newest_conflict(version, tags)
    if conflict:
        print(f"::error::version {version} is not newer than the existing tag {conflict}; "
              "release versions must only go up (WordPress updates by version_compare)")
        return 1
    print(f"version order: {version} is newer than all {len(release_tags(tags))} release tags")
    return 0


if __name__ == "__main__":
    sys.exit(main(sys.argv))
