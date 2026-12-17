#!/usr/bin/env bash
#
# Push one subtree of this monorepo to its package repository.
#
# Every directory under packages/ is one Composer package, and Packagist only
# indexes a package from the root of a repository. This script performs that
# split: `packages/<m>/` becomes the whole tree of Ixaya/manager-module-<m>.
#
#   tools/split.sh main              → split at main and mirror it to each package's
#                                      default branch (force: the package branch is
#                                      a generated mirror, never edited by hand)
#   tools/split.sh <module>-v<X.Y.Z> → split at that tag and push the tag <X.Y.Z>
#                                      to that one package repository. Tags are
#                                      pushed without --force: a published version
#                                      is never rewritten, the release fails instead.
#
# The tag must agree with packages/<module>/module.json; CI checks that before
# this runs (php tools/validate-modules.php --tag=<tag>).
#
# Environment:
#   SPLIT_DEPLOY_KEYS   JSON map {module: private key}. One deploy key per package
#                       repository (GitHub refuses to reuse one key in two repos),
#                       kept in a single secret because Actions cannot read a
#                       secret whose name it computes at run time.
#   SPLIT_SSH_KEY_FILE  a single private key, used for every module. This is the
#                       escape hatch for a local run; the workflow uses the map.
#   PHP_BIN             php binary used to read the key map (default: php)
#   SPLIT_DRY_RUN=1     do the splits and print what would be pushed, no network.
#
set -euo pipefail

ref="${1:-}"
if [[ -z "$ref" ]]; then
    echo "usage: tools/split.sh <branch|tag>" >&2
    exit 2
fi

dry_run="${SPLIT_DRY_RUN:-0}"
org="${SPLIT_ORG:-Ixaya}"

subtree_usage="$(git subtree 2>&1 || true)"
if [[ "$subtree_usage" != *"usage: git subtree"* ]]; then
    echo "git subtree is not installed; on Debian/Ubuntu: apt-get install -y git-subtree" >&2
    exit 3
fi

# Resolve the key for one module: the explicit file wins, otherwise the map.
# The map's keys are written under one directory created by the main shell, so the
# EXIT trap can remove them: a key written inside "$( )" would leak to /tmp.
key_dir=""
if [[ -z "${SPLIT_SSH_KEY_FILE:-}" && -n "${SPLIT_DEPLOY_KEYS:-}" ]]; then
    key_dir="$(mktemp -d)"
    chmod 700 "$key_dir"
fi
key_for() {
    local module="$1"
    if [[ -n "${SPLIT_SSH_KEY_FILE:-}" ]]; then
        printf '%s' "$SPLIT_SSH_KEY_FILE"
        return 0
    fi
    if [[ -z "$key_dir" ]]; then
        return 1
    fi
    local file="$key_dir/$module"
    "${PHP_BIN:-php}" -r '
        $map = json_decode((string) getenv("SPLIT_DEPLOY_KEYS"), true);
        $key = $map[$argv[1]] ?? "";
        if ($key === "") { exit(1); }
        echo $key, "\n";
    ' "$module" > "$file" || {
        rm -f "$file"
        return 1
    }
    chmod 600 "$file"
    printf '%s' "$file"
}

cleanup() {
    if [[ -n "$key_dir" && -d "$key_dir" ]]; then
        find "$key_dir" -type f -exec rm -f {} +
        rmdir "$key_dir" 2>/dev/null || true
    fi
}
trap cleanup EXIT

if [[ "$dry_run" != "1" && -z "${SPLIT_SSH_KEY_FILE:-}" && -z "${SPLIT_DEPLOY_KEYS:-}" ]]; then
    echo "no split key: set SPLIT_DEPLOY_KEYS (map) or SPLIT_SSH_KEY_FILE (single)" >&2
    exit 3
fi

git_ssh_for() {
    printf 'ssh -i %s -o IdentitiesOnly=yes -o StrictHostKeyChecking=accept-new' "$1"
}

# Which mode are we in, and which modules does it cover?
if git rev-parse -q --verify "refs/tags/$ref" >/dev/null; then
    mode=tag
    if [[ ! "$ref" =~ ^([a-z][a-z0-9_]{1,40})-v([0-9]+\.[0-9]+\.[0-9]+)$ ]]; then
        echo "tag $ref is not <module>-vMAJOR.MINOR.PATCH" >&2
        exit 4
    fi
    module="${BASH_REMATCH[1]}"
    version="${BASH_REMATCH[2]}"
    if [[ ! -d "packages/$module" ]]; then
        echo "no packages/$module in this tree" >&2
        exit 4
    fi
    modules=("$module")
    revision="refs/tags/$ref"
else
    mode=branch
    if ! git rev-parse -q --verify "refs/heads/$ref" >/dev/null && ! git rev-parse -q --verify "$ref^{commit}" >/dev/null; then
        echo "ref $ref is neither a tag nor a commit" >&2
        exit 4
    fi
    revision="$ref"
    mapfile -t modules < <(cd packages && for d in */; do [[ -f "${d}module.json" ]] && echo "${d%/}"; done)
fi

if [[ ${#modules[@]} -eq 0 ]]; then
    echo "no modules under packages/" >&2
    exit 5
fi

echo "split: mode=$mode ref=$ref revision=$revision modules=${modules[*]}"

for module in "${modules[@]}"; do
    url="git@github.com:$org/manager-module-$module.git"
    echo "--- $module → $url"

    git subtree split --prefix="packages/$module" "$revision" -b "split/$module" >/dev/null
    sha="$(git rev-parse "split/$module")"
    echo "    split commit $sha"

    if [[ "$dry_run" == "1" ]]; then
        echo "    would push refs/heads/split/$module → refs/heads/main (force)"
        if [[ "$mode" == "tag" ]]; then
            echo "    would push refs/tags/split-tag/$module/$version → refs/tags/$version"
        fi
        continue
    fi

    module_key="$(key_for "$module")" || {
        echo "no deploy key for $module: add one to SPLIT_DEPLOY_KEYS" >&2
        exit 6
    }
    git_ssh="$(git_ssh_for "$module_key")"

    # The package's default branch is a generated mirror: it is overwritten,
    # never merged. Its tags are the released versions and are never forced.
    GIT_SSH_COMMAND="$git_ssh" git push --force "$url" \
        "refs/heads/split/$module:refs/heads/main"

    if [[ "$mode" == "tag" ]]; then
        git tag -f "split-tag/$module/$version" "split/$module" >/dev/null
        GIT_SSH_COMMAND="$git_ssh" git push "$url" \
            "refs/tags/split-tag/$module/$version:refs/tags/$version"
        echo "    tag $version pushed"
    fi
done

echo "split: done"
