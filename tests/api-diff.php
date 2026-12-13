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

use tp\TouchPointWP\Tests\ApiDiff;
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

$result   = ApiDiff::compare($base, $cur);
$breaking = $result['breaking'];
$additive = $result['additive'];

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
