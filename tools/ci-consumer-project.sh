#!/usr/bin/env bash
#
# Build the consumer project a module's gates run inside.
#
# A Manager module is not a project: its PHPStan config, its PHPUnit config and
# its tests all resolve against a project that has the framework installed. This
# script builds that project from the framework's own sample/ scaffold, points
# Composer at modules/ of this monorepo and installs every module in it, so the
# gates run against the code in this repository and nothing else.
#
#   tools/ci-consumer-project.sh /tmp/consumer
#   cd /tmp/consumer && vendor/bin/phpstan analyse -c vendor/ixaya/manager-module-wiki/phpstan.neon
#
# Environment:
#   PHP_BIN                php binary (default: php)
#   COMPOSER_BIN           composer binary or phar (default: composer)
#   MGR_CONSTRAINT         framework constraint (default: ^2.5)
#
# The project it produces is disposable: nothing is committed from it.
set -euo pipefail

target="${1:-}"
if [[ -z "$target" ]]; then
    echo "usage: tools/ci-consumer-project.sh <target-dir>" >&2
    exit 2
fi

php_bin="${PHP_BIN:-php}"
composer_bin="${COMPOSER_BIN:-composer}"
constraint="${MGR_CONSTRAINT:-^2.5}"
monorepo="$(cd "$(dirname "$0")/.." && pwd)"
mkdir -p "$target"
target="$(cd "$target" && pwd)"

run_composer() {
    if [[ "$composer_bin" == *.phar ]]; then
        "$php_bin" "$composer_bin" "$@"
    else
        "$composer_bin" "$@"
    fi
}

prefer_install="${COMPOSER_PREFER_INSTALL:-dist}"

# A module whose dependency chain has no installable version is withheld from
# the consumer project instead of taking every other gate down with it: its own
# gates are skipped with a notice, and the reason is printed where the skip
# happens rather than left to be rediscovered.
skip_reason() {
    case "$1" in
    saml)
        echo "onelogin/php-saml 4.6.0 (latest) requires robrichards/xmlseclibs ^4.0, and every 3.x/4.x xmlseclibs release is blocked by a security advisory (PKSA-8t27-w1tz-x58n for >=4.0.0,<5.0.3; PKSA-b8d5-f8d4-sfzq and PKSA-qm13-mzrz-mrcy for <4.0.0); the fix ships only in xmlseclibs 5.0.3 and no php-saml release accepts it"
        ;;
    *) return 1 ;;
    esac
}

# 1. A project that only asks for the framework: it brings sample/ with it.
if [[ ! -f "$target/composer.json" ]]; then
    cat > "$target/composer.json" <<JSON
{
    "name": "ixaya/modules-consumer",
    "type": "project",
    "require": {
        "php": "^8.3",
        "ixaya/manager": "$constraint"
    },
    "require-dev": {
        "phpstan/phpstan": "^2.1",
        "phpunit/phpunit": "^12.0"
    },
    "minimum-stability": "dev",
    "prefer-stable": true,
    "config": {
        "allow-plugins": false,
        "sort-packages": true
    }
}
JSON
fi

echo "consumer: installing the framework in $target"
run_composer --working-dir="$target" install --no-interaction --no-progress --prefer-install="$prefer_install"

# 2. The scaffold a project copies once, from the package that just landed.
echo "consumer: laying out sample/ over the project"
cp -a "$target/vendor/ixaya/manager/sample/." "$target/"

# 3. Every module of this monorepo, as a path repository.
echo "consumer: installing the monorepo modules"
for dir in "$monorepo"/modules/*/; do
    module="$(basename "$dir")"
    [[ -f "$dir/module.json" ]] || continue
    if reason="$(skip_reason "$module")"; then
        echo "consumer: skipping $module — $reason"
        continue
    fi
    run_composer --working-dir="$target" config "repositories.$module" path "$dir"
    run_composer --working-dir="$target" require --no-interaction --no-progress --prefer-install="$prefer_install" \
        "ixaya/manager-module-$module:@dev"
done

# 4. The HMVC loader and manager/tools resolve a module by directory name under
# a module location, and 2.5.x does not look in vendor/ yet: link each package
# where both of them find it (card t_ebc96500 will make this unnecessary).
echo "consumer: linking the modules into application/modules"
for dir in "$monorepo"/modules/*/; do
    module="$(basename "$dir")"
    [[ -f "$dir/module.json" ]] || continue
    skip_reason "$module" > /dev/null && continue
    ln -sfn "../../vendor/ixaya/manager-module-$module" "$target/application/modules/$module"
done

# 5. bin/cli_run.sh ships placeholders (/usr/bin/php, /home/example/app/public).
sed -i "s|^php_bin=.*|php_bin=$(command -v "$php_bin")|" "$target/bin/cli_run.sh"
sed -i "s|^public_path=.*|public_path=$target/public|" "$target/bin/cli_run.sh"

echo "consumer: ready in $target"
