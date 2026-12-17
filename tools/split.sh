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
#   SPLIT_SSH_KEY_FILE  private key with write access to the package repos
#                       (default: ~/.ssh/split). A deploy key per package repo,
#                       added with write access, is the setup we use.
#   SPLIT_DRY_RUN=1     do the splits and print what would be pushed, no network.
#
set -euo pipefail

ref="${1:-}"
if [[ -z "$ref" ]]; then
    echo "usage: tools/split.sh <branch|tag>" >&2
    exit 2
fi

key="${SPLIT_SSH_KEY_FILE:-$HOME/.ssh/split}"
dry_run="${SPLIT_DRY_RUN:-0}"
org="${SPLIT_ORG:-Ixaya}"

subtree_usage="$(git subtree 2>&1 || true)"
if [[ "$subtree_usage" != *"usage: git subtree"* ]]; then
    echo "git subtree is not installed; on Debian/Ubuntu: apt-get install -y git-subtree" >&2
    exit 3
fi

if [[ "$dry_run" != "1" && ! -r "$key" ]]; then
    echo "no readable key at $key (set SPLIT_SSH_KEY_FILE)" >&2
    exit 3
fi

git_ssh="ssh -i $key -o IdentitiesOnly=yes -o StrictHostKeyChecking=accept-new"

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
