#!/usr/bin/env bash
#
# Create the two platform pieces a new module needs, and print the one step a
# human has to do in a browser.
#
#   tools/new-module.sh <name>
#
# What it does, idempotently (running it twice changes nothing):
#   1. creates Ixaya/manager-module-<name> if it does not exist;
#   2. generates that repository's deploy key (ed25519, no passphrase), adds it
#      with write access, and rebuilds the SPLIT_DEPLOY_KEYS secret from the
#      local key directory — the secret cannot be read back, so the map is
#      always rebuilt whole instead of patched;
#   3. prints the exact Packagist URL for the third step, which is manual.
#
# Environment:
#   GITHUB_TOKEN | GH_TOKEN   token with admin on the Ixaya org (required).
#                             Never printed, never written to disk.
#   IXAYA_MODULE_KEYS         directory holding one private key per module
#                             (default: $HOME/.ixaya/module-deploy-keys, mode 700).
#                             It is the only source of SPLIT_DEPLOY_KEYS: if a
#                             module already in packages/ has no key there, the
#                             script refuses rather than shipping a map that
#                             would break that module's split.
#   SPLIT_ORG                 GitHub org (default: Ixaya)
#   PHP_BIN                   php binary (default: php)
#
# It never prints key material and never writes a key outside the key directory.
set -euo pipefail

name="${1:-}"
if [[ ! "$name" =~ ^[a-z][a-z0-9_]{1,40}$ ]]; then
    echo "usage: tools/new-module.sh <name>   (name: [a-z][a-z0-9_]{1,40})" >&2
    exit 2
fi

org="${SPLIT_ORG:-Ixaya}"
keys_dir="${IXAYA_MODULE_KEYS:-$HOME/.ixaya/module-deploy-keys}"
php="${PHP_BIN:-php}"
root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
repo="$org/manager-module-$name"
api="https://api.github.com"

token="${GITHUB_TOKEN:-${GH_TOKEN:-}}"
if [[ -z "$token" ]]; then
    echo "no token: set GITHUB_TOKEN (or GH_TOKEN) with admin on $org" >&2
    exit 3
fi

# The token goes in a 600 header file: never in argv, never in the output.
hdr_file="$(mktemp)"
resp_file="$(mktemp)"
chmod 600 "$hdr_file"
printf 'Authorization: token %s\n' "$token" > "$hdr_file"
trap 'rm -f "$hdr_file" "$resp_file" "${map_file:-}"' EXIT

# Prints the HTTP status; the body lands in $resp_file (never mixed with it).
gh_api() {
    local method="$1" path="$2" body="${3:-}"
    local args=(-sS -o "$resp_file" -X "$method" --max-time 60 -H "@$hdr_file"
                -H 'Accept: application/vnd.github+json' -H 'X-GitHub-Api-Version: 2022-11-28'
                -H 'User-Agent: ixaya-new-module' -w '%{http_code}')
    if [[ -n "$body" ]]; then
        args+=(-H 'Content-Type: application/json' -d "$body")
    fi
    curl "${args[@]}" "$api$path"
}

# 1. the repository
code="$(gh_api GET "/repos/$repo")"
if [[ "$code" == "200" ]]; then
    echo "repo $repo: already exists"
elif [[ "$code" == "404" ]]; then
    code="$(gh_api POST "/orgs/$org/repos" \
        "{\"name\":\"manager-module-$name\",\"auto_init\":false,\"private\":false,\"has_issues\":true}")"
    if [[ "$code" != "201" ]]; then
        echo "cannot create $repo (HTTP $code): $(sed 's/.*"message": *"\([^"]*\)".*/\1/' "$resp_file")" >&2
        exit 4
    fi
    echo "repo $repo: created"
else
    echo "cannot read $repo (HTTP $code)" >&2
    exit 4
fi

# 2. the deploy key
mkdir -p "$keys_dir"
chmod 700 "$keys_dir"
key_file="$keys_dir/$name"
if [[ -f "$key_file" ]]; then
    echo "deploy key: reusing $key_file"
else
    # Created from the main shell on purpose: a key written inside "$( )" is lost
    # to the EXIT trap and the private half stays in /tmp.
    ssh-keygen -q -t ed25519 -N "" -C "$name split key ($org/manager-modules)" -f "$key_file"
    chmod 600 "$key_file"
    echo "deploy key: generated $key_file"
fi

pubkey="$(cat "$key_file.pub")"
code="$(gh_api GET "/repos/$repo/keys?per_page=100")"
if [[ "$code" != "200" ]]; then
    echo "cannot list deploy keys of $repo (HTTP $code)" >&2
    exit 5
fi
found=0
"$php" -r '
    // GitHub returns the key without its comment, so compare type + body only.
    $normalise = static function (string $k): string {
        $parts = preg_split("/\s+/", trim($k)) ?: [];
        return implode(" ", array_slice($parts, 0, 2));
    };
    $keys = json_decode((string) file_get_contents($argv[1]), true);
    $want = $normalise($argv[2]);
    if (!is_array($keys)) { exit(2); }
    foreach ($keys as $k) { if ($normalise((string) $k["key"]) === $want) { exit(0); } }
    exit(1);
' "$resp_file" "$pubkey" || found=$?
if [[ "$found" == "0" ]]; then
    echo "deploy key: already on $repo"
elif [[ "$found" == "2" ]]; then
    echo "the deploy key list of $repo is not JSON; refusing to guess" >&2
    exit 5
else
    body="$("$php" -r 'echo json_encode(["title"=>"manager-modules split","key"=>$argv[1],"read_only"=>false]);' "$pubkey")"
    code="$(gh_api POST "/repos/$repo/keys" "$body")"
    if [[ "$code" != "201" ]]; then
        echo "cannot add the deploy key to $repo (HTTP $code): $(sed 's/.*"message": *"\([^"]*\)".*/\1/' "$resp_file")" >&2
        exit 5
    fi
    echo "deploy key: added to $repo with write access"
fi

# 3. rebuild SPLIT_DEPLOY_KEYS from the key directory
map_file="$(mktemp)"
missing=""
for dir in "$root"/packages/*/; do
    module="$(basename "$dir")"
    if [[ ! -f "$keys_dir/$module" ]]; then
        missing="$missing $module"
    fi
done
if [[ -n "$missing" ]]; then
    cat >&2 <<EOF
refusing to rebuild SPLIT_DEPLOY_KEYS: no private key for$missing in $keys_dir

The secret cannot be read back, so it can only be rebuilt whole. Put the missing
keys in $keys_dir (one file per module, named after the module) and run this
again. Today's map also covers: $name.
EOF
    exit 6
fi
"$php" -r '
    $dir = rtrim($argv[1], "/");
    $modules = [];
    foreach (scandir($dir) as $entry) {
        $path = $dir . "/" . $entry;
        if ($entry[0] === "." || !is_file($path) || substr($entry, -4) === ".pub") { continue; }
        $modules[$entry] = file_get_contents($path);
    }
    ksort($modules);
    echo json_encode($modules);
' "$keys_dir" > "$map_file"

map_modules="$("$php" -r 'echo implode(", ", array_keys(json_decode(stream_get_contents(STDIN), true)));' < "$map_file")"
# gh is the only writer here: it seals the value with the repository's public key.
if ! command -v gh >/dev/null 2>&1; then
    echo "gh is required to write the secret (it seals it for the repository)" >&2
    exit 7
fi
GH_TOKEN="$token" gh secret set SPLIT_DEPLOY_KEYS --repo "$org/manager-modules" < "$map_file" >/dev/null
echo "secret SPLIT_DEPLOY_KEYS: rebuilt with $map_modules"

cat <<EOF

Two of the three steps are done. The third is manual, in a browser:

  1. https://packagist.org/packages/submit
     → paste  https://github.com/$repo  → Submit

  That submission also installs the GitHub service hook
  (https://packagist.org/api/github, events push + repository_advisory), so no
  hook has to be added by hand: measured on rbac and passkeys, 17-dic-2026.

Then write the module itself: packages/$name/ in this monorepo, and
\`$php tools/validate-modules.php\` must print 0 error(s).
EOF
