<?php
declare(strict_types=1);

/**
 * Self-test of the contract gate: proves tools/validate-modules.php fails on a
 * manifest that breaks contract v1, and says which field broke it.
 *
 * A gate nobody has seen fail is not a gate. For every case below the script
 * copies this tree to a scratch directory, mutates one manifest, runs the gate
 * there and asserts the exit code and the message. Nothing under packages/ in
 * this tree is touched.
 *
 * The module the fixture cases add is named from the reserved `self_test_`
 * prefix (PROBE_MODULE), never after a real package: a fixture called like a
 * real module measures that module instead of the fixture, which is how
 * `settings` broke three cases the day packages/settings landed. The second case
 * below fails the run if packages/ ever takes the name.
 *
 * Usage: php tools/self-test.php
 */

/** @var list<array{0: string, 1: callable, 2: string}> $cases */
$cases = [];

// The fixture module the cases below add under packages/. `self_test_` is
// reserved for this script: no module may carry it, and the case below fails
// the run by name if one ever does.
const PROBE_MODULE = 'self_test_probe';

// The cases run against a copy of *this* tree, so the module count they assert
// has to follow it: a case that adds one module expects the count plus one.
$packageDirectories = 0;
foreach (scandir(dirname(__DIR__) . '/packages') ?: [] as $entry) {
    if ($entry !== '.' && $entry !== '..' && is_dir(dirname(__DIR__) . '/packages/' . $entry)) {
        $packageDirectories++;
    }
}
$cases[] = ['an untouched tree passes', static function (string $tmp): void {
}, '0 error(s) over'];

// The fixture cases write into packages/<PROBE_MODULE>/ on a copy of this tree,
// so the name has to be free here. A collision is not a module that breaks the
// contract — it is this script measuring the wrong thing — so it is reported by
// name instead of being renamed away: a silent collision is a lying case.
$cases[] = ['the fixture module name is free in packages/', static function (string $tmp): void {
    if (is_dir($tmp . '/packages/' . PROBE_MODULE)) {
        throw new RuntimeException(
            'packages/' . PROBE_MODULE . ' exists, so the fixture cases would measure that '
            . 'module instead of the fixture; rename the package or PROBE_MODULE'
        );
    }
}, '0 error(s) over ' . $packageDirectories . ' module(s)'];

$cases[] = ['an unknown field is an error, not ignored', static function (string $tmp): void {
    editJson($tmp . '/packages/demo/module.json', static function (array $m): array {
        $m['future_field'] = true;
        return $m;
    });
}, 'demo: future_field: unknown field'];

$cases[] = ['name must equal the directory name', static function (string $tmp): void {
    editJson($tmp . '/packages/demo/module.json', static function (array $m): array {
        $m['name'] = 'demo_two';
        return $m;
    });
}, 'demo: name: must equal the package directory name'];

$cases[] = ['a required field cannot be missing', static function (string $tmp): void {
    editJson($tmp . '/packages/demo/module.json', static function (array $m): array {
        unset($m['contract']);
        return $m;
    });
}, 'demo: contract: missing required field'];

$cases[] = ['title is at most 60 characters', static function (string $tmp): void {
    editJson($tmp . '/packages/demo/module.json', static function (array $m): array {
        $m['title'] = str_repeat('x', 61);
        return $m;
    });
}, 'demo: title: longer than 60 characters (61)'];

$cases[] = ['description is one line of at most 160 characters', static function (string $tmp): void {
    editJson($tmp . '/packages/demo/module.json', static function (array $m): array {
        $m['description'] = str_repeat('x', 161);
        return $m;
    });
}, 'demo: description: longer than 160 characters (161)'];

$cases[] = ['version is MAJOR.MINOR.PATCH', static function (string $tmp): void {
    editJson($tmp . '/packages/demo/module.json', static function (array $m): array {
        $m['version'] = '0.1';
        return $m;
    });
}, 'demo: version: must be MAJOR.MINOR.PATCH'];

$cases[] = ['contract must be the integer 1', static function (string $tmp): void {
    editJson($tmp . '/packages/demo/module.json', static function (array $m): array {
        $m['contract'] = 2;
        return $m;
    });
}, 'demo: contract: must be the integer 1'];

$cases[] = ['license is an SPDX identifier', static function (string $tmp): void {
    editJson($tmp . '/packages/demo/module.json', static function (array $m): array {
        $m['license'] = 'MIT-ish';
        return $m;
    });
}, 'demo: license: not an SPDX identifier'];

// R4: the prefix a module declares must cover the tables its migrations create.
$cases[] = ['a table outside the declared prefixes is an error', static function (string $tmp): void {
    editJson($tmp . '/packages/wiki/module.json', static function (array $m): array {
        $m['tables'] = ['other_'];
        return $m;
    });
}, 'wiki: tables: table wiki_pages'];

$cases[] = ['a module that creates tables declares no prefix', static function (string $tmp): void {
    editJson($tmp . '/packages/wiki/module.json', static function (array $m): array {
        unset($m['tables']);
        return $m;
    });
}, 'wiki: tables: migrations create tables but no prefix is declared'];

// A new module is not obliged to bring migrations: contract v1 makes them
// optional. The gate used to die on that (RecursiveDirectoryIterator over a
// missing directory, exit 255) and stopped naming the fields that were wrong.
$cases[] = ['a new module without migrations passes', static function (string $tmp): void {
    addNewModule($tmp, PROBE_MODULE, static fn (array $m): array => $m);
}, '0 error(s) over ' . ($packageDirectories + 1) . ' module(s)'];

$cases[] = ['a new module without migrations still names the broken field', static function (string $tmp): void {
    addNewModule($tmp, PROBE_MODULE, static function (array $m): array {
        $m['future_field'] = true;
        return $m;
    });
}, PROBE_MODULE . ': future_field: unknown field'];

// The other half of that guard: a path named migrations/ that is not a
// directory is not "no migrations". It used to die with exit 255; with the
// is_dir() guard it would pass silently, which is the same defect inverted.
$cases[] = ['a migrations file instead of a directory is an error', static function (string $tmp): void {
    addNewModule($tmp, PROBE_MODULE, static fn (array $m): array => $m);
    file_put_contents($tmp . '/packages/' . PROBE_MODULE . '/migrations', "-- a regular file, not a directory\n");
}, PROBE_MODULE . ': migrations: must be a directory'];

// A symlink named migrations/ that resolves to nothing is the same "not
// traversable" case, and file_exists() is false for it, so the check has to
// look at the link itself or it passes in silence again.
$cases[] = ['a migrations symlink that points nowhere is an error', static function (string $tmp): void {
    addNewModule($tmp, PROBE_MODULE, static fn (array $m): array => $m);
    symlink($tmp . '/packages/' . PROBE_MODULE . '/nowhere', $tmp . '/packages/' . PROBE_MODULE . '/migrations');
}, PROBE_MODULE . ': migrations: must be a directory'];

// R5: a port without its interface does not count.
$cases[] = ['a port needs contracts/{port}.php', static function (string $tmp): void {
    editJson($tmp . '/packages/demo/module.json', static function (array $m): array {
        $m['provides'] = ['vision' => ['deterministic']];
        return $m;
    });
}, 'demo: provides: port vision has no contracts/vision.php'];

$cases[] = ['requires names a module of this monorepo', static function (string $tmp): void {
    editJson($tmp . '/packages/demo/module.json', static function (array $m): array {
        $m['requires'] = ['nowhere' => '^1.0'];
        return $m;
    });
}, 'demo: requires: module nowhere is not in this monorepo'];

$cases[] = ['requires is satisfied by the declared version', static function (string $tmp): void {
    editJson($tmp . '/packages/demo/module.json', static function (array $m): array {
        $m['requires'] = ['wiki' => '^9.0'];
        return $m;
    });
}, 'demo: requires: module wiki is'];

$cases[] = ['manager is a constraint v1 understands', static function (string $tmp): void {
    editJson($tmp . '/packages/demo/module.json', static function (array $m): array {
        $m['manager'] = 'latest';
        return $m;
    });
}, 'demo: manager: not a version constraint'];

$cases[] = ['entrypoint names a class that exists', static function (string $tmp): void {
    editJson($tmp . '/packages/wiki/module.json', static function (array $m): array {
        $m['entrypoint'] = 'Wiki_missing_lib';
        return $m;
    });
}, 'wiki: entrypoint: libraries/Wiki_missing_lib.php does not exist'];

$cases[] = ['composer.json declares the module package type', static function (string $tmp): void {
    editJson($tmp . '/packages/demo/composer.json', static function (array $c): array {
        $c['type'] = 'library';
        return $c;
    });
}, 'demo: composer.json: type must be ixaya-manager-module'];

$cases[] = ['the release tag agrees with the manifest version', static function (string $tmp): void {
}, 'demo: tag: the tag says 9.9.9 but module.json says'];

function editJson(string $path, callable $mutator): void
{
    $decoded = json_decode((string) file_get_contents($path), true);
    $decoded = $mutator($decoded);
    file_put_contents($path, json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
}

/**
 * Writes a whole new package under packages/<name>/ — the path a brand new
 * module takes. It deliberately carries no migrations/, which is legal v1.
 *
 * Refuses an existing directory: a suppressed mkdir() would write module.json
 * over the real module, and the case would pass while measuring it.
 */
function addNewModule(string $tmp, string $name, callable $mutator): void
{
    $dir = $tmp . '/packages/' . $name;
    if (is_dir($dir)) {
        throw new RuntimeException('packages/' . $name . ' already exists: the fixture would overwrite it');
    }
    mkdir($dir, 0777, true);
    $manifest = $mutator([
        'name' => $name,
        'contract' => 1,
        'version' => '0.1.0',
        'manager' => '^2.5',
        'title' => ucfirst($name),
        'description' => 'A module with no migrations of its own.',
        'license' => 'MIT',
    ]);
    file_put_contents(
        $dir . '/module.json',
        json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n"
    );
    file_put_contents(
        $dir . '/composer.json',
        json_encode([
            'name' => 'ixaya/manager-module-' . $name,
            'type' => 'ixaya-manager-module',
            'require' => ['php' => '^8.2'],
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n"
    );
}

function copyTree(string $from, string $to): void
{
    @mkdir($to, 0777, true);
    foreach (scandir($from) ?: [] as $entry) {
        if ($entry === '.' || $entry === '..') {
            continue;
        }
        $source = $from . '/' . $entry;
        $target = $to . '/' . $entry;
        if (is_dir($source)) {
            copyTree($source, $target);
        } else {
            copy($source, $target);
        }
    }
}

function removeTree(string $path): void
{
    if (!is_dir($path)) {
        return;
    }
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($iterator as $entry) {
        $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
    }
    rmdir($path);
}

function runGate(string $gate, array $arguments): array
{
    $command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($gate);
    foreach ($arguments as $argument) {
        $command .= ' ' . escapeshellarg($argument);
    }
    $output = [];
    exec($command . ' 2>&1', $output, $status);

    return [$status, implode("\n", $output)];
}

$root = dirname(__DIR__);
$gate = $root . '/tools/validate-modules.php';
$scratch = sys_get_temp_dir() . '/validate-self-test-' . getmypid();

copyTree($root . '/tools', $scratch . '/tools');
$failures = 0;
$index = 0;

foreach ($cases as [$name, $mutate, $expected]) {
    $index++;
    // Each case starts from a clean copy: a case that adds a whole module must
    // not leak it into the next one.
    removeTree($scratch . '/packages');
    copyTree($root . '/packages', $scratch . '/packages');
    // A case can refuse to set up (the probe name is taken, the fixture would
    // overwrite a real module). That is not the gate failing: it is this
    // instrument measuring the wrong tree, and it is reported as such.
    try {
        $mutate($scratch);
    } catch (RuntimeException $exception) {
        $failures++;
        printf("FAIL %2d  %s (instrument: %s)\n", $index, $name, $exception->getMessage());
        continue;
    }
    $arguments = [];
    if (str_contains($name, 'release tag')) {
        $arguments[] = '--tag=demo-v9.9.9';
    }
    [$status, $output] = runGate($scratch . '/tools/validate-modules.php', $arguments);

    // The expectation says who must pass: expecting the "0 error(s)" summary
    // means exit 0, anything else means the gate has to fail.
    $wantsFailure = !str_contains($expected, '0 error(s) over');
    $statusOk = $wantsFailure ? $status === 1 : $status === 0;
    $messageOk = str_contains($output, $expected);

    if ($statusOk && $messageOk) {
        printf("PASS %2d  %s\n", $index, $name);
    } else {
        $failures++;
        printf("FAIL %2d  %s (exit %d, expected %s%s)\n", $index, $name, $status, $wantsFailure ? '1' : '0', str_contains($output, $expected) ? '' : ', message not found');
        echo $output . "\n";
    }
}

echo $failures === 0
    ? sprintf("\n%d/%d PASS: the gate fails on every broken manifest and names the field\n", count($cases), count($cases))
    : sprintf("\n%d case(s) FAILED\n", $failures);

exit($failures === 0 ? 0 : 1);
