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
 * Usage: php tools/self-test.php
 */

/** @var list<array{0: string, 1: callable, 2: string}> $cases */
$cases = [];
$cases[] = ['an untouched tree passes', static function (string $tmp): void {
}, '0 error(s) over'];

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
    copyTree($root . '/packages', $scratch . '/packages');
    $mutate($scratch);
    $arguments = [];
    if (str_contains($name, 'release tag')) {
        $arguments[] = '--tag=demo-v9.9.9';
    }
    [$status, $output] = runGate($scratch . '/tools/validate-modules.php', $arguments);

    $wantsFailure = !str_contains($name, 'untouched');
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
