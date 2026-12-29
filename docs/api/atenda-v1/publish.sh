#!/usr/bin/env bash
#
# Publishes the Atenda v1 API documentation as a static site:
#
#   bash docs/api/atenda-v1/publish.sh            # build dist/ only
#   CLOUDFLARE_API_TOKEN=... bash .../publish.sh --deploy
#
# The repository is the single source: `openapi.yaml` and `qr-boleto.md` are
# rendered here, nothing is written back into docs/ by hand.
#
# Deploying needs a Cloudflare API token with the Pages permission and the account
# id (CLOUDFLARE_ACCOUNT_ID); neither ever lives in this repository.
set -euo pipefail

HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
DIST="$HERE/dist"
PROJECT="${CF_PAGES_PROJECT:-atenda-api-docs}"
REDOCLY="@redocly/cli@2.99.0"
MARKED="marked@15.0.7"

rm -rf "$DIST"
mkdir -p "$DIST/api"

echo "== render the reference from openapi.yaml"
npx --yes "$REDOCLY" build-docs "$HERE/openapi.yaml" -o "$DIST/api/index.html"

echo "== render the QR specification"
npx --yes "$MARKED" -i "$HERE/qr-boleto.md" -o "$DIST/qr-body.html"

cat > "$DIST/qr-boleto.html" <<'HTML'
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Atenda v1 - ticket QR format</title>
<style>
  body { margin:0; font:16px/1.55 -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif; color:#1a1a1a; background:#fff; }
  nav { display:flex; gap:1.25rem; align-items:center; padding:.75rem 1.5rem; border-bottom:1px solid #e6e6e6; font-size:.9rem; }
  nav a { color:#0b57d0; text-decoration:none; }
  main { max-width:46rem; margin:0 auto; padding:1.5rem 1.5rem 4rem; }
  pre { background:#f6f8fa; padding:.8rem 1rem; overflow-x:auto; border-radius:6px; }
  code { font-family:ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size:.875em; }
  table { border-collapse:collapse; width:100%; margin:1rem 0; font-size:.925rem; }
  th, td { border:1px solid #e0e0e0; padding:.4rem .6rem; text-align:left; vertical-align:top; }
  th { background:#f6f8fa; }
</style>
</head>
<body>
<nav><strong>Atenda v1</strong> <a href="./">API reference</a> <a href="qr-boleto.html">Ticket QR format</a> <a href="openapi.yaml">openapi.yaml</a></nav>
<main>
HTML
# shellcheck disable=SC2129
cat "$DIST/qr-body.html" >> "$DIST/qr-boleto.html"
cat >> "$DIST/qr-boleto.html" <<'HTML'
</main>
</body>
</html>
HTML
rm "$DIST/qr-body.html"

cp "$HERE/openapi.yaml" "$DIST/openapi.yaml"

cat > "$DIST/index.html" <<'HTML'
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Atenda v1 API documentation</title>
<style>
  body { margin:0; font:16px/1.6 -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif; color:#1a1a1a; background:#fff; }
  main { max-width:40rem; margin:0 auto; padding:3rem 1.5rem 4rem; }
  h1 { font-size:1.6rem; margin:0 0 .25rem; }
  p.lead { color:#444; margin-top:0; }
  ul { list-style:none; padding:0; margin:2rem 0 0; }
  li { border-top:1px solid #e6e6e6; padding:1rem 0; }
  li:last-child { border-bottom:1px solid #e6e6e6; }
  a { color:#0b57d0; text-decoration:none; font-weight:600; }
  span { display:block; color:#555; font-size:.925rem; margin-top:.2rem; }
  footer { margin-top:2.5rem; color:#666; font-size:.85rem; }
</style>
</head>
<body>
<main>
  <h1>Atenda v1 - module API</h1>
  <p class="lead">The read contract shared by the administration panel, the attendee pages
  and the mobile app. Twelve operations, one envelope, one ticket QR format.</p>
  <ul>
    <li><a href="api/">API reference</a><span>Every documented operation, rendered from <code>openapi.yaml</code> (OpenAPI 3.1).</span></li>
    <li><a href="qr-boleto">Ticket QR format</a><span>The single format for the mobile app and the web panel: payload, signature, size, revocation.</span></li>
    <li><a href="openapi.yaml">openapi.yaml</a><span>The document itself, for code generation and CI linting.</span></li>
  </ul>
  <footer>Source: <code>docs/api/atenda-v1/</code> in the Ixaya manager-modules repository. MIT licensed.
  No credentials and no customer data are published here.</footer>
</main>
</body>
</html>
HTML

echo "== site built in $DIST"
find "$DIST" -type f -printf '  %P  %s bytes\n' | sort

if [[ "${1:-}" != "--deploy" ]]; then
    echo
    echo "not deployed: pass --deploy with CLOUDFLARE_API_TOKEN and CLOUDFLARE_ACCOUNT_ID"
    exit 0
fi

: "${CLOUDFLARE_API_TOKEN:?CLOUDFLARE_API_TOKEN is required to deploy}"
: "${CLOUDFLARE_ACCOUNT_ID:?CLOUDFLARE_ACCOUNT_ID is required to deploy}"

echo "== deploy to Cloudflare Pages project $PROJECT"
npx --yes wrangler@3.112.0 pages deploy "$DIST" --project-name="$PROJECT" --branch=main --commit-dirty=true
