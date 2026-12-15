<?php
/**
 * Compares two descriptions of the plugin's API (as built by ApiSurface, then decoded from JSON) and sorts the
 * differences into BREAKING (could break a theme or other code that uses the API) and ADDITIVE (new, and harmless to
 * existing code).  Used by both the API surface test and `composer api-diff`.
 *
 * Lists (hooks, templates, interfaces, traits) are compared by name, not by position, so an addition in the middle of
 * a list is just an addition.
 */

namespace tp\TouchPointWP\Tests;

class ApiDiff
{
    /**
     * @param array $base The older (baseline) API description.
     * @param array $cur  The current API description.
     *
     * @return array{breaking: array<int, array{what: string, detail: string}>, additive: array<int, array{what: string, detail: string}>}
     */
    public static function compare(array $base, array $cur): array
    {
        $changes = [];
        $add     = function (string $level, string $what, string $detail) use (&$changes) {
            $changes[] = ['level' => $level, 'what' => $what, 'detail' => $detail];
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
                    foreach (['kind', 'abstract', 'final'] as $k) {
                        if (($bc[$k] ?? null) !== ($cc[$k] ?? null)) {
                            $add('breaking', $cn, "$k: " . json_encode($bc[$k] ?? null) . ' -> ' . json_encode($cc[$k] ?? null));
                        }
                    }
                    // Gaining a parent class where there was none can't break anything that worked before; changing or
                    // removing one can.
                    if (($bc['parent'] ?? null) !== ($cc['parent'] ?? null)) {
                        $add(
                            ($bc['parent'] ?? null) === null ? 'additive' : 'breaking',
                            $cn,
                            'parent: ' . json_encode($bc['parent'] ?? null) . ' -> ' . json_encode($cc['parent'] ?? null)
                        );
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
                        [$lvl, $desc] = self::paramDiff($bm['parameters'], $cm['parameters']);
                        if ($lvl !== '') {
                            $add($lvl, $label($name), $desc);
                        }
                        foreach (self::fieldDiffs($bm, $cm, ['parameters']) as $k => $v) {
                            // A return type where there was none can't break callers.
                            $ok = $k === 'returnType' && ($bm['returnType'] ?? null) === null;
                            $add($ok ? 'additive' : 'breaking', $label($name), "$k $v");
                        }
                    } else {
                        foreach (self::fieldDiffs($bm, $cm) as $k => $v) {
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

        $strip = function (array $c): array {
            return ['what' => $c['what'], 'detail' => $c['detail']];
        };
        return [
            'breaking' => array_map($strip, array_values(array_filter($changes, function ($c) {
                return $c['level'] === 'breaking';
            }))),
            'additive' => array_map($strip, array_values(array_filter($changes, function ($c) {
                return $c['level'] === 'additive';
            }))),
        ];
    }

    /**
     * Describes a member's changed fields, e.g. "returnType: null -> bool".
     *
     * @param array    $a    Older description.
     * @param array    $b    Newer description.
     * @param string[] $skip Fields to ignore.
     *
     * @return array<string, string> Field name => description of the change.
     */
    private static function fieldDiffs(array $a, array $b, array $skip = []): array
    {
        $out = [];
        foreach (array_unique(array_merge(array_keys($a), array_keys($b))) as $k) {
            if (in_array($k, $skip, true) || ($a[$k] ?? null) === ($b[$k] ?? null)) {
                continue;
            }
            $out[$k] = json_encode($a[$k] ?? null) . ' -> ' . json_encode($b[$k] ?? null);
        }
        return $out;
    }

    /**
     * Splits a type declaration into its member types, so `?Foo`, `Foo|null`, and `null|Foo` compare as the same set.
     *
     * @param ?string $type A type as reflection prints it.  Null means no declaration.
     *
     * @return ?string[] Sorted member types, or null if there is no declaration.
     */
    private static function typeSet(?string $type): ?array
    {
        if ($type === null) {
            return null;
        }
        if ($type[0] === '?') {
            $type = substr($type, 1) . '|null';
        }
        $parts = array_unique(explode('|', $type));
        sort($parts);
        return $parts;
    }

    /**
     * Whether a parameter's type accepts everything it used to.  Callers can't be broken by that.
     *
     * @param ?string $old Previous type declaration.
     * @param ?string $new New type declaration.
     *
     * @return bool
     */
    private static function isWidened(?string $old, ?string $new): bool
    {
        if ($new === null) {
            return true; // No declaration accepts anything.
        }
        $o = self::typeSet($old);
        if ($o === null || in_array('mixed', $o, true)) {
            return false;
        }
        $n = self::typeSet($new);
        return in_array('mixed', $n, true) || array_diff($o, $n) === [];
    }

    /**
     * Compares two parameter lists.
     *
     * @param array $a Older parameters.
     * @param array $b Newer parameters.
     *
     * @return array{0: string, 1: string} Level, and description.  Level is '' if they're the same.
     */
    private static function paramDiff(array $a, array $b): array
    {
        if ($a === $b) {
            return ['', ''];
        }
        $common   = min(count($a), count($b));
        $additive = [];
        for ($i = 0; $i < $common; $i++) {
            if ($a[$i] === $b[$i]) {
                continue;
            }
            $d = self::fieldDiffs($a[$i], $b[$i]);
            // A parameter that accepts more types than before is harmless; any other change is conservatively breaking.
            if (array_keys($d) === ['type'] && self::isWidened($a[$i]['type'] ?? null, $b[$i]['type'] ?? null)) {
                $additive[] = 'parameter #' . ($i + 1) . ' $' . $a[$i]['name'] . ' accepts more types (' . $d['type'] . ')';
                continue;
            }
            return ['breaking', 'parameter #' . ($i + 1) . ' $' . $a[$i]['name'] . ' (' . implode('; ', array_map(
                function ($k, $v) {
                    return "$k $v";
                },
                array_keys($d),
                $d
            )) . ')'];
        }
        if (count($b) > count($a)) {
            $extra = array_slice($b, $common);
            foreach ($extra as $p) {
                if (!$p['optional'] && !$p['variadic']) {
                    return ['breaking', 'new required parameter $' . $p['name']];
                }
            }
            $additive[] = 'new optional parameter(s) ' . implode(', ', array_map(function ($p) {
                return '$' . $p['name'];
            }, $extra));
        } elseif (count($b) < count($a)) {
            return ['breaking', 'parameter(s) removed: ' . implode(', ', array_map(function ($p) {
                return '$' . $p['name'];
            }, array_slice($a, $common)))];
        }
        return ['additive', implode('; ', $additive)];
    }
}
