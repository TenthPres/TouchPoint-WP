<?php
/**
 * Reports how the plugin's current API differs from the API snapshot at a git ref, sorting the differences into
 * BREAKING (could break a theme or other code that uses the API) and ADDITIVE (new, and harmless to existing code).
 *
 * Usage:  composer api-diff [-- <ref>] [--json] [--fail-on-breaking]
 *
 *  <ref>               Git ref whose tests/api-surface.json is the baseline.  Default: origin/master.
 *  --json              Output machine-readable JSON instead of text.
 *  --fail-on-breaking  Exit with status 1 if any breaking change is found (for CI).
 *
 * The "current API" is built from the code in the working tree, not from the snapshot file here, so this works
 * whether or not the snapshot has been regenerated.  Among classes and their members, it only sees what is tagged
 * `@api`, so an untagged member that changed or disappeared is invisible to it; removing a tag from a member,
 * however, is reported as breaking.  Hooks and templates are always included, tagged or not.
 */

use tp\TouchPointWP\Tests\ApiSurface;

require_once __DIR__ . '/bootstrap.php';

$ref    = 'origin/master';
$json   = false;
$strict = false;
foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--json') {
        $json = true;
    } elseif ($arg === '--fail-on-breaking') {
        $strict = true;
    } elseif (strpos($arg, '--') === 0) {
        fwrite(STDERR, "Unknown option: $arg\n");
        exit(2);
    } else {
        $ref = $arg;
    }
}

$root = dirname(__DIR__);
$cmd  = 'git -C ' . escapeshellarg($root) . ' show ' . escapeshellarg($ref . ':tests/api-surface.json') . ' 2>&1';
$raw  = shell_exec($cmd);
$base = is_string($raw) ? json_decode($raw, true) : null;
if (!is_array($base)) {
    fwrite(STDERR, "Could not read tests/api-surface.json at '$ref'.\n" . trim((string)$raw) . "\n");
    exit(2);
}
$cur = json_decode(ApiSurface::encode(ApiSurface::build()), true); // Round trip, so both sides are plain decoded JSON.

/** @var array<int, array{level: string, what: string, detail: string}> $changes */
$changes = [];
$add     = function (string $level, string $what, string $detail) use (&$changes) {
    $changes[] = ['level' => $level, 'what' => $what, 'detail' => $detail];
};

/** Describes a member's changed fields, e.g. "returnType: null -> bool". */
$fieldDiffs = function (array $a, array $b, array $skip = []): array {
    $out = [];
    foreach (array_unique(array_merge(array_keys($a), array_keys($b))) as $k) {
        if (in_array($k, $skip, true) || ($a[$k] ?? null) === ($b[$k] ?? null)) {
            continue;
        }
        $out[$k] = json_encode($a[$k] ?? null) . ' -> ' . json_encode($b[$k] ?? null);
    }
    return $out;
};

/**
 * Compares two parameter lists.
 * @return array{0: string, 1: string} Level, and description.  Level is '' if they're the same.
 */
$paramDiff = function (array $a, array $b) use ($fieldDiffs): array {
    if ($a === $b) {
        return ['', ''];
    }
    $common = min(count($a), count($b));
    for ($i = 0; $i < $common; $i++) {
        if ($a[$i] !== $b[$i]) {
            $d = $fieldDiffs($a[$i], $b[$i]);
            // A parameter that gains a type or loses a by-ref/variadic is still a change; be conservative.
            return ['breaking', 'parameter #' . ($i + 1) . ' $' . $a[$i]['name'] . ' (' . implode('; ', array_map(
                function ($k, $v) {
                    return "$k $v";
                },
                array_keys($d),
                $d
            )) . ')'];
        }
    }
    if (count($b) > count($a)) {
        $extra = array_slice($b, $common);
        foreach ($extra as $p) {
            if (!$p['optional'] && !$p['variadic']) {
                return ['breaking', 'new required parameter $' . $p['name']];
            }
        }
        return ['additive', 'new optional parameter(s) ' . implode(', ', array_map(function ($p) {
            return '$' . $p['name'];
        }, $extra))];
    }
    return ['breaking', 'parameter(s) removed: ' . implode(', ', array_map(function ($p) {
        return '$' . $p['name'];
    }, array_slice($a, $common)))];
};

$baseClasses = $base['classes'] ?? [];
$curClasses  = $cur['classes'] ?? [];

foreach ($baseClasses as $cn => $bc) {
    $cc = $curClasses[$cn] ?? null;

    if ($cc === null) {
        $add('breaking', $cn, 'no longer has any @api members, or no longer exists');
        continue;
    }

    if (!empty($bc['api'])) {
        if (empty($cc['api'])) {
            $add('breaking', $cn, 'class is no longer tagged @api, or no longer exists');
        } else {
            foreach (['kind', 'abstract', 'final', 'parent'] as $k) {
                if (($bc[$k] ?? null) !== ($cc[$k] ?? null)) {
                    $add('breaking', $cn, "$k: " . json_encode($bc[$k] ?? null) . ' -> ' . json_encode($cc[$k] ?? null));
                }
            }
            foreach (['interfaces', 'traits'] as $k) {
                foreach (array_diff($bc[$k] ?? [], $cc[$k] ?? []) as $x) {
                    $add('breaking', $cn, "$k: no longer includes $x");
                }
                foreach (array_diff($cc[$k] ?? [], $bc[$k] ?? []) as $x) {
                    $add('additive', $cn, "$k: now includes $x");
                }
            }
        }
    }

    foreach (['constants', 'properties', 'methods'] as $group) {
        $label = function (string $name) use ($cn, $group) {
            return $group === 'constants' ? "$cn::$name"
                : ($group === 'properties' ? "$cn::\$$name" : "$cn::$name()");
        };
        foreach ($bc[$group] ?? [] as $name => $bm) {
            $cm = $cc[$group][$name] ?? null;
            if ($cm === null) {
                $add('breaking', $label($name), 'removed, or no longer tagged @api');
                continue;
            }
            if ($group === 'methods') {
                [$lvl, $desc] = $paramDiff($bm['parameters'], $cm['parameters']);
                if ($lvl !== '') {
                    $add($lvl, $label($name), $desc);
                }
                foreach ($fieldDiffs($bm, $cm, ['parameters']) as $k => $v) {
                    // A return type where there was none can't break callers.
                    $ok = $k === 'returnType' && ($bm['returnType'] ?? null) === null;
                    $add($ok ? 'additive' : 'breaking', $label($name), "$k $v");
                }
            } else {
                foreach ($fieldDiffs($bm, $cm) as $k => $v) {
                    $add('breaking', $label($name), "$k $v");
                }
            }
        }
        foreach ($cc[$group] ?? [] as $name => $_) {
            if (!isset($bc[$group][$name])) {
                $add('additive', $label($name), 'new');
            }
        }
    }
}
foreach ($curClasses as $cn => $cc) {
    if (!isset($baseClasses[$cn])) {
        $add('additive', $cn, 'new' . (empty($cc['api']) ? ' (members only)' : ''));
    }
}

foreach (['hooks' => 'hook', 'templates' => 'template'] as $group => $noun) {
    $b = $base[$group] ?? [];
    $c = $cur[$group] ?? [];
    foreach (array_diff($b, $c) as $x) {
        $add('breaking', "$noun $x", 'removed');
    }
    foreach (array_diff($c, $b) as $x) {
        $add('additive', "$noun $x", 'new');
    }
}

$breaking = array_values(array_filter($changes, function ($c) {
    return $c['level'] === 'breaking';
}));
$additive = array_values(array_filter($changes, function ($c) {
    return $c['level'] === 'additive';
}));

if ($json) {
    echo json_encode(['baseline' => $ref, 'breaking' => $breaking, 'additive' => $additive], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
} else {
    echo "API changes since the snapshot at $ref\n";
    foreach (['BREAKING' => $breaking, 'ADDITIVE' => $additive] as $title => $list) {
        echo "\n$title (" . count($list) . ")\n";
        if (!$list) {
            echo "  none\n";
        }
        foreach ($list as $c) {
            echo '  ' . $c['what'] . ' - ' . $c['detail'] . "\n";
        }
    }
}

exit($strict && $breaking ? 1 : 0);
