<?php
declare(strict_types=1);

/**
 * Contract v1 gate for the modules in this monorepo.
 *
 * Every directory under packages/ that carries a module.json is validated
 * against the module contract v1 (see https://manager.ixaya.org/modules/contract).
 * The rules that need no database and no consumer project are enforced here:
 *
 *   name         [a-z][a-z0-9_]{1,40}, identical to the package directory name
 *   contract     integer, 1 today
 *   version      MAJOR.MINOR.PATCH
 *   manager      version constraint of ixaya/manager (^, ~, =, <, <=, >, >=, X.Y.*, ||, AND)
 *   title        at most 60 characters
 *   description  one line, at most 160 characters
 *   license      SPDX identifier from the list below
 *   requires     {module: constraint}; every named module exists here and its version satisfies
 *   provides     {port: [ids]}; contracts/{port}.php (or contracts/{Port}_port.php) exists
 *   tables       prefixes; every table a migration creates starts with one of them (R4)
 *   entrypoint   libraries/{Entrypoint}.php declares that class
 *   unknown fields are errors, not ignored
 *
 * The package side of the contract (composer.json) is checked too: type
 * ixaya-manager-module, name ixaya/manager-module-<module>, php in require.
 *
 * Output is `module: field: reason` per problem, the same shape as
 * `bin/cli_run.sh manager/tools modules verify`, and the exit code is 1 when
 * anything fails, so it works as a build gate.
 *
 * Usage: php tools/validate-modules.php [--tag=<module>-v<version>]
 *        --tag asserts that the tag being released matches the manifest version.
 */

const ALLOWED_FIELDS = [
    'name', 'contract', 'version', 'manager', 'title', 'description', 'license',
    'requires', 'provides', 'tables', 'entrypoint',
];

const REQUIRED_FIELDS = [
    'name', 'contract', 'version', 'manager', 'title', 'description', 'license',
];

const SPDX = [
    '0BSD', 'AGPL-3.0-only', 'AGPL-3.0-or-later', 'Apache-2.0', 'BSD-2-Clause',
    'BSD-3-Clause', 'CC0-1.0', 'EUPL-1.2', 'GPL-2.0-only', 'GPL-2.0-or-later',
    'GPL-3.0-only', 'GPL-3.0-or-later', 'ISC', 'LGPL-2.1-only', 'LGPL-2.1-or-later',
    'LGPL-3.0-only', 'LGPL-3.0-or-later', 'MIT', 'MPL-2.0', 'Unlicense',
];

/** @var list<string> */
$problems = [];

function problem(string $module, string $field, string $reason): void
{
    global $problems;
    $problems[] = $module . ': ' . $field . ': ' . $reason;
}

function isList(mixed $value): bool
{
    return is_array($value) && array_is_list($value);
}

function isAssoc(mixed $value): bool
{
    return is_array($value) && !array_is_list($value);
}

/** A constraint as the contract allows it: ^X.Y, ~X.Y, =X, <X, <=X, >X, >=X, X.Y.*, ||, AND. */
function validConstraint(string $constraint): bool
{
    $alternatives = preg_split('/\s*\|\|\s*/', trim($constraint));
    if ($alternatives === false || $alternatives === []) {
        return false;
    }

    foreach ($alternatives as $alternative) {
        $terms = preg_split('/[\s,]+/', trim($alternative), -1, PREG_SPLIT_NO_EMPTY);
        if ($terms === false || $terms === []) {
            return false;
        }
        foreach ($terms as $term) {
            if (preg_match('/^(?:\^|~|=|>=|<=|>|<)?\d+(?:\.\d+){0,2}(?:\.\*)?$/', $term) !== 1) {
                return false;
            }
        }
    }

    return true;
}

function compareVersions(string $a, string $b): int
{
    $parse = static function (string $v): array {
        $parts = explode('.', $v);
        return [(int) ($parts[0] ?? 0), (int) ($parts[1] ?? 0), (int) ($parts[2] ?? 0)];
    };
    [$a1, $a2, $a3] = $parse($a);
    [$b1, $b2, $b3] = $parse($b);

    return [$a1, $a2, $a3] <=> [$b1, $b2, $b3];
}

function satisfies(string $version, string $constraint): bool
{
    foreach (preg_split('/\s*\|\|\s*/', trim($constraint)) ?: [] as $alternative) {
        $ok = true;
        foreach (preg_split('/[\s,]+/', trim($alternative), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $term) {
            if (!satisfiesTerm($version, $term)) {
                $ok = false;
                break;
            }
        }
        if ($ok) {
            return true;
        }
    }

    return false;
}

function satisfiesTerm(string $version, string $term): bool
{
    if (preg_match('/^(\^|~|=|>=|<=|>|<)?(\d+(?:\.\d+){0,2})(\.\*)?$/', $term, $m) !== 1) {
        return false;
    }
    $operator = $m[1];
    $base = $m[2];
    $wildcard = isset($m[3]) && $m[3] === '.*';

    if ($wildcard || $operator === '^' || $operator === '~') {
        $parts = array_map('intval', explode('.', $base));
        if ($wildcard) {
            $upper = $parts;
            $last = count($upper) - 1;
            $upper[$last]++;
            for ($i = $last + 1; $i < 3; $i++) {
                $upper[$i] = 0;
            }
            $upperString = implode('.', array_pad($upper, 3, 0));
        } elseif ($operator === '^') {
            if ($parts[0] > 0 || count($parts) === 1) {
                $upperString = ($parts[0] + 1) . '.0.0';
            } elseif (($parts[1] ?? 0) > 0) {
                $upperString = '0.' . ($parts[1] + 1) . '.0';
            } else {
                $upperString = '0.0.' . (($parts[2] ?? 0) + 1);
            }
        } else { // ~
            if (count($parts) === 1) {
                $upperString = ($parts[0] + 1) . '.0.0';
            } else {
                $upperString = $parts[0] . '.' . ($parts[1] + 1) . '.0';
            }
        }

        return compareVersions($version, $base) >= 0 && compareVersions($version, $upperString) < 0;
    }

    return match ($operator) {
        null, '=' => compareVersions($version, $base) === 0,
        '>=' => compareVersions($version, $base) >= 0,
        '>' => compareVersions($version, $base) > 0,
        '<=' => compareVersions($version, $base) <= 0,
        '<' => compareVersions($version, $base) < 0,
        default => false,
    };
}

/**
 * Every table literal a module's migrations create, per R4's heuristic.
 *
 * migrations/ is optional in contract v1: `tables` is only required when there
 * are migrations. A module without that directory creates no tables, so the
 * answer is an empty list — constructing the iterator anyway throws
 * UnexpectedValueException (exit 255) and hides the manifest errors the gate
 * exists to name.
 */
function createdTables(string $moduleDir): array
{
    $tables = [];
    if (!is_dir($moduleDir . '/migrations')) {
        return $tables;
    }
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($moduleDir . '/migrations', FilesystemIterator::SKIP_DOTS)
    );
    foreach ($iterator as $file) {
        if (!$file instanceof SplFileInfo || $file->getExtension() !== 'php') {
            continue;
        }
        $source = (string) file_get_contents($file->getPathname());
        if (preg_match_all('/create_table\s*\(\s*([\'"])([A-Za-z0-9_]+)\1/', $source, $m) > 0) {
            foreach ($m[2] as $table) {
                $tables[$table] = $file->getFilename();
            }
        }
        if (preg_match_all('/\$table_name\s*=\s*([\'"])([A-Za-z0-9_]+)\1/', $source, $m) > 0) {
            foreach ($m[2] as $table) {
                $tables[$table] = $file->getFilename();
            }
        }
    }

    return $tables;
}

function validateModule(string $dir, array $packages): void
{
    $module = basename($dir);
    $manifestPath = $dir . '/module.json';

    if (!is_file($manifestPath)) {
        problem($module, 'module.json', 'missing');

        return;
    }

    $raw = (string) file_get_contents($manifestPath);
    try {
        $manifest = json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
    } catch (JsonException $e) {
        problem($module, 'module.json', 'not valid JSON: ' . $e->getMessage());

        return;
    }
    if (!is_array($manifest) || array_is_list($manifest)) {
        problem($module, 'module.json', 'must be a JSON object');

        return;
    }

    foreach (array_keys($manifest) as $field) {
        if (!in_array($field, ALLOWED_FIELDS, true)) {
            problem($module, (string) $field, 'unknown field: not part of contract v1');
        }
    }
    foreach (REQUIRED_FIELDS as $field) {
        if (!array_key_exists($field, $manifest)) {
            problem($module, $field, 'missing required field');
        }
    }

    if (array_key_exists('name', $manifest)) {
        $name = $manifest['name'];
        if (!is_string($name) || preg_match('/^[a-z][a-z0-9_]{1,40}$/', $name) !== 1) {
            problem($module, 'name', 'must match [a-z][a-z0-9_]{1,40}');
        } elseif ($name !== $module) {
            problem($module, 'name', 'must equal the package directory name (' . $module . ')');
        }
    }

    if (array_key_exists('contract', $manifest)) {
        if ($manifest['contract'] !== 1) {
            problem($module, 'contract', 'must be the integer 1 (contract v1)');
        }
    }

    if (array_key_exists('version', $manifest)) {
        $version = $manifest['version'];
        if (!is_string($version) || preg_match('/^\d+\.\d+\.\d+$/', $version) !== 1) {
            problem($module, 'version', 'must be MAJOR.MINOR.PATCH');
        }
    }

    if (array_key_exists('manager', $manifest)) {
        $manager = $manifest['manager'];
        if (!is_string($manager) || !validConstraint($manager)) {
            problem($module, 'manager', 'not a version constraint v1 understands');
        }
    }

    if (array_key_exists('title', $manifest)) {
        $title = $manifest['title'];
        if (!is_string($title) || trim($title) === '') {
            problem($module, 'title', 'must be a non-empty string');
        } elseif (mb_strlen($title) > 60) {
            problem($module, 'title', 'longer than 60 characters (' . mb_strlen($title) . ')');
        }
    }

    if (array_key_exists('description', $manifest)) {
        $description = $manifest['description'];
        if (!is_string($description) || trim($description) === '') {
            problem($module, 'description', 'must be a non-empty string');
        } elseif (mb_strlen($description) > 160) {
            problem($module, 'description', 'longer than 160 characters (' . mb_strlen($description) . ')');
        } elseif (str_contains($description, "\n")) {
            problem($module, 'description', 'must be one line');
        }
    }

    if (array_key_exists('license', $manifest)) {
        $license = $manifest['license'];
        if (!is_string($license) || !in_array($license, SPDX, true)) {
            problem($module, 'license', 'not an SPDX identifier this gate knows: ' . var_export($license, true));
        }
    }

    if (array_key_exists('requires', $manifest)) {
        $requires = $manifest['requires'];
        if (!isAssoc($requires)) {
            problem($module, 'requires', 'must be an object of {module: constraint}');
        } else {
            foreach ($requires as $required => $constraint) {
                $required = (string) $required;
                if (preg_match('/^[a-z][a-z0-9_]{1,40}$/', $required) !== 1) {
                    problem($module, 'requires', 'module name not valid: ' . $required);
                    continue;
                }
                if (!is_string($constraint) || !validConstraint($constraint)) {
                    problem($module, 'requires', 'constraint for ' . $required . ' not understood');
                    continue;
                }
                if ($required === 'manager') {
                    continue;
                }
                if (!isset($packages[$required])) {
                    problem($module, 'requires', 'module ' . $required . ' is not in this monorepo');
                    continue;
                }
                $requiredVersion = $packages[$required];
                if ($requiredVersion !== null && !satisfies($requiredVersion, $constraint)) {
                    problem(
                        $module,
                        'requires',
                        'module ' . $required . ' is ' . $requiredVersion . ', which does not satisfy ' . $constraint
                    );
                }
            }
        }
    }

    if (array_key_exists('provides', $manifest)) {
        $provides = $manifest['provides'];
        if (!isAssoc($provides)) {
            problem($module, 'provides', 'must be an object of {port: [ids]}');
        } else {
            foreach ($provides as $port => $ids) {
                $port = (string) $port;
                if (preg_match('/^[a-z][a-z0-9_]*$/', $port) !== 1) {
                    problem($module, 'provides', 'port name not valid: ' . $port);
                    continue;
                }
                if (!isList($ids) || $ids === []) {
                    problem($module, 'provides', 'port ' . $port . ' needs a non-empty list of ids');
                } else {
                    foreach ($ids as $id) {
                        if (!is_string($id) || trim($id) === '') {
                            problem($module, 'provides', 'port ' . $port . ' has a non-string id');
                        }
                    }
                }
                $interface = $dir . '/contracts/' . $port . '.php';
                $legacy = $dir . '/contracts/' . ucfirst($port) . '_port.php';
                if (!is_file($interface) && !is_file($legacy)) {
                    problem($module, 'provides', 'port ' . $port . ' has no contracts/' . $port . '.php');
                }
            }
        }
    }

    $declaredPrefixes = [];
    if (array_key_exists('tables', $manifest)) {
        $tables = $manifest['tables'];
        if (!isList($tables)) {
            problem($module, 'tables', 'must be a list of prefixes');
        } else {
            foreach ($tables as $prefix) {
                if (!is_string($prefix) || preg_match('/^[a-z][a-z0-9_]*$/', $prefix) !== 1) {
                    problem($module, 'tables', 'prefix not valid: ' . var_export($prefix, true));
                } else {
                    $declaredPrefixes[] = $prefix;
                }
            }
        }
    }

    if (array_key_exists('entrypoint', $manifest)) {
        $entrypoint = $manifest['entrypoint'];
        if (!is_string($entrypoint) || preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $entrypoint) !== 1) {
            problem($module, 'entrypoint', 'must be a bare class name');
        } else {
            $file = $dir . '/libraries/' . $entrypoint . '.php';
            if (!is_file($file)) {
                problem($module, 'entrypoint', 'libraries/' . $entrypoint . '.php does not exist');
            } elseif (preg_match('/\b(class|interface|trait)\s+' . preg_quote($entrypoint, '/') . '\b/', (string) file_get_contents($file)) !== 1) {
                problem($module, 'entrypoint', 'libraries/' . $entrypoint . '.php does not declare ' . $entrypoint);
            }
        }
    }

    // migrations/ is optional, but a path by that name that is not a directory
    // is not "no migrations": it is a manifest that cannot be read, and the
    // guard in createdTables() would otherwise swallow it as an empty list.
    // A dangling symlink resolves to nothing, so file_exists() alone misses it.
    $migrationsPath = $dir . '/migrations';
    if (!is_dir($migrationsPath) && (file_exists($migrationsPath) || is_link($migrationsPath))) {
        problem($module, 'migrations', 'must be a directory');
    }

    // R4: the tables a migration creates start with a declared prefix.
    $created = createdTables($dir);
    if ($created !== [] && $declaredPrefixes === []) {
        problem($module, 'tables', 'migrations create tables but no prefix is declared');
    }
    foreach ($created as $table => $file) {
        $covered = false;
        foreach ($declaredPrefixes as $prefix) {
            if (str_starts_with($table, $prefix)) {
                $covered = true;
                break;
            }
        }
        if (!$covered) {
            problem($module, 'tables', 'table ' . $table . ' (' . $file . ') does not start with a declared prefix');
        }
    }

    // The package side: composer.json of the module.
    $composerPath = $dir . '/composer.json';
    if (!is_file($composerPath)) {
        problem($module, 'composer.json', 'missing');

        return;
    }
    try {
        $composer = json_decode((string) file_get_contents($composerPath), true, 32, JSON_THROW_ON_ERROR);
    } catch (JsonException $e) {
        problem($module, 'composer.json', 'not valid JSON: ' . $e->getMessage());

        return;
    }
    if (!is_array($composer)) {
        problem($module, 'composer.json', 'must be a JSON object');

        return;
    }
    if (($composer['type'] ?? null) !== 'ixaya-manager-module') {
        problem($module, 'composer.json', 'type must be ixaya-manager-module');
    }
    $expectedName = 'ixaya/manager-module-' . $module;
    if (($composer['name'] ?? null) !== $expectedName) {
        problem($module, 'composer.json', 'name must be ' . $expectedName);
    }
    if (!isset($composer['require']['php']) || !is_string($composer['require']['php'])) {
        problem($module, 'composer.json', 'require.php is missing');
    }
    if (isset($composer['version'])) {
        problem($module, 'composer.json', 'version belongs in module.json and the tag, not here');
    }
}

// ---------------------------------------------------------------------------

$root = dirname(__DIR__);
$tag = null;
foreach (array_slice($argv, 1) as $argument) {
    if (str_starts_with($argument, '--tag=')) {
        $tag = substr($argument, 6);
    } elseif ($argument === '--help' || $argument === '-h') {
        fwrite(STDOUT, "usage: php tools/validate-modules.php [--tag=<module>-v<version>]\n");
        exit(0);
    } else {
        fwrite(STDERR, "unknown argument: " . $argument . "\n");
        exit(2);
    }
}

$packagesDir = $root . '/packages';
if (!is_dir($packagesDir)) {
    fwrite(STDERR, "no packages/ directory at " . $root . "\n");
    exit(2);
}

/** @var array<string, string|null> $packages module name => declared version */
$packages = [];
$directories = [];
foreach (scandir($packagesDir) ?: [] as $entry) {
    $dir = $packagesDir . '/' . $entry;
    if ($entry === '.' || $entry === '..' || !is_dir($dir)) {
        continue;
    }
    $directories[$entry] = $dir;
    $version = null;
    if (is_file($dir . '/module.json')) {
        $decoded = json_decode((string) file_get_contents($dir . '/module.json'), true);
        if (is_array($decoded) && isset($decoded['version']) && is_string($decoded['version'])) {
            $version = $decoded['version'];
        }
    }
    $packages[$entry] = $version;
}

if ($directories === []) {
    fwrite(STDERR, "packages/ is empty: there is nothing to validate\n");
    exit(2);
}

foreach ($directories as $dir) {
    validateModule($dir, $packages);
}

if ($tag !== null) {
    if (preg_match('/^(.+)-v(\d+\.\d+\.\d+)$/', $tag, $m) !== 1) {
        problem($tag, 'tag', 'must be <module>-vMAJOR.MINOR.PATCH');
    } else {
        $module = $m[1];
        $version = $m[2];
        if (!isset($packages[$module])) {
            problem($module, 'tag', 'no packages/' . $module . ' in this monorepo');
        } elseif ($packages[$module] !== $version) {
            problem(
                $module,
                'tag',
                'the tag says ' . $version . ' but module.json says '
                . var_export($packages[$module], true)
            );
        }
    }
}

if ($problems !== []) {
    foreach ($problems as $line) {
        fwrite(STDOUT, $line . "\n");
    }
    fwrite(STDOUT, sprintf("%d error(s) over %d module(s)\n", count($problems), count($directories)));
    exit(1);
}

fwrite(STDOUT, sprintf("0 error(s) over %d module(s)\n", count($directories)));
exit(0);
