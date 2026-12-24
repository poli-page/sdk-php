#!/usr/bin/env bash
# scripts/check-contract-version.sh — the release's major.minor must be the
# pinned API contract's, and a removed public symbol needs a major bump.
#
# Usage: scripts/check-contract-version.sh [X.Y.Z]   (or vX.Y.Z, or a prerelease)
# Without a version, it checks the one src/Internal/Version.php carries.
#
# The public symbols of src/ (scripts/public-symbols.php) are compared with
# those of the last release: the highest stable vX.Y.Z tag of `origin` below the
# release. One that is gone fails the release unless it bumps the major, or,
# while the major is 0, the minor.
#
# The SDK shares its major.minor with the Poli Page API, so a release X.Y.z
# must pass the API contract X.Y. This reads the contract commit pinned in
# api-contract.pin (never its `vX.Y.Z` label), lists the
# contract repository's tags, and fails unless that commit carries a stable
# tag vX.Y.Z with the release's major.minor. Patch numbers are free.
#
# Run by scripts/release.sh and by the Release workflow. API_CONTRACT_REMOTE
# overrides the contract repository (a test points it at a local one).

set -euo pipefail

REPO_ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
REMOTE="${API_CONTRACT_REMOTE:-https://github.com/poli-page/api-contract.git}"

fail() { echo "check-contract-version: $1" >&2; exit 1; }

[ "$#" -le 1 ] || fail "usage: $(basename "$0") [X.Y.Z]"
requested="${1:-$(sed -n "s/.*const VERSION = '\([^']*\)'.*/\1/p" "$REPO_ROOT/src/Internal/Version.php")}"
version="${requested#v}"
if ! [[ "$version" =~ ^([0-9]+)\.([0-9]+)\.[0-9]+(-[A-Za-z0-9.-]+)?$ ]]; then
    fail "release version '$requested' is not X.Y.Z"
fi
release_minor="${BASH_REMATCH[1]}.${BASH_REMATCH[2]}"

# The first line of api-contract.pin: "<40-hex commit> vX.Y.Z", read by every workflow that runs the contract.
contract_sha="$(sed -n '1s/^\([0-9a-f]\{40\}\) v[0-9][0-9A-Za-z.-]*$/\1/p' "$REPO_ROOT/api-contract.pin" 2>/dev/null || true)"
[ -n "$contract_sha" ] || fail "api-contract.pin: the first line must be '<40-hex commit> vX.Y.Z'"

# The part of a version a breaking change has to raise.
compatibility() {
    [[ "${1#v}" =~ ^([0-9]+)\.([0-9]+) ]]
    if [ "${BASH_REMATCH[1]}" = 0 ]; then echo "0.${BASH_REMATCH[2]}"; else echo "${BASH_REMATCH[1]}"; fi
}

# The last release is read from origin: the Release workflow's checkout has no tags.
sdk_tags="$(git -C "$REPO_ROOT" ls-remote --tags --refs origin)" || fail "cannot list the tags of origin"
base="v${version%%-*}"
last="$(
    { awk '{ sub(/^refs\/tags\//, "", $2); print $2 }' <<<"$sdk_tags" | grep -E '^v[0-9]+\.[0-9]+\.[0-9]+$' || true; echo "$base"; } \
        | sort -V -u | awk -v base="$base" '$0 == base { print previous; exit } { previous = $0 }'
)"
if [ -n "$last" ] && [ "$(compatibility "$last")" = "$(compatibility "$version")" ]; then
    git -C "$REPO_ROOT" fetch --quiet --no-tags origin "refs/tags/$last" || fail "cannot fetch $last from origin"
    # PHP reads the released src/ inside its tar: nothing to unpack.
    stem="$(mktemp)"
    trap 'rm -f "$stem" "$stem.tar"' EXIT
    git -C "$REPO_ROOT" archive --output="$stem.tar" FETCH_HEAD src || fail "cannot read the src/ of $last"
    released="$(php "$REPO_ROOT/scripts/public-symbols.php" "phar://$stem.tar/src")" \
        || fail "cannot list the public symbols of $last"
    current="$(php "$REPO_ROOT/scripts/public-symbols.php" "$REPO_ROOT/src")" \
        || fail "cannot list the public symbols of src/"
    removed="$(LC_ALL=C comm -23 <(echo "$released") <(echo "$current"))"
    [ -z "$removed" ] || fail "release v$version removes public symbols of $last, which takes a major bump (a minor one before 1.0.0):
$removed"
fi

tags="$(git ls-remote --tags "$REMOTE")" || fail "cannot list the tags of $REMOTE"

# An annotated tag is listed twice: its own object, then `^{}` with the commit
# it points at. A lightweight tag is listed once, with its commit.
stable_tags="$(
    awk -v sha="$contract_sha" '$1 == sha { ref = $2; sub(/^refs\/tags\//, "", ref); sub(/\^\{\}$/, "", ref); print ref }' <<<"$tags" \
        | grep -E '^v[0-9]+\.[0-9]+\.[0-9]+$' | sort -u -V || true
)"
short_sha="${contract_sha:0:8}"
if [ -z "$stable_tags" ]; then
    fail "release v$version needs the API contract v$release_minor.x, but the pinned contract commit $short_sha has no stable vX.Y.Z tag: pin a released contract"
fi

while IFS= read -r tag; do
    if [[ "$tag" =~ ^v([0-9]+)\.([0-9]+)\. ]] && [ "${BASH_REMATCH[1]}.${BASH_REMATCH[2]}" = "$release_minor" ]; then
        echo "API contract $tag ($short_sha) matches release v$version"
        exit 0
    fi
done <<<"$stable_tags"

pinned="$(tr '\n' ' ' <<<"$stable_tags" | sed 's/ $//')"
# The newest of the commit's tags, which may carry two (an unchanged contract).
[[ "$(tail -n 1 <<<"$stable_tags")" =~ ^v([0-9]+)\.([0-9]+)\. ]]
fail "release v$version and the pinned API contract $pinned ($short_sha) differ in major.minor: pin the contract v$release_minor.x, or release v${BASH_REMATCH[1]}.${BASH_REMATCH[2]}.x"
