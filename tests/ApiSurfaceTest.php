<?php

namespace tp\TouchPointWP\Tests;

use PHPUnit\Framework\TestCase;

/**
 * Fails when the plugin's public API changes in a way that could break a theme or other code that uses it (something
 * removed or changed), so those changes are deliberate (and versioned/documented) rather than accidental.  Additions
 * never fail; they're reported, and recorded when the snapshot is next regenerated.  See tests/README.md.
 */
class ApiSurfaceTest extends TestCase
{
    private const HINT = "\nIf this change is intentional, update docs, then run `composer update-api-snapshot` and commit the result.";

    private static array $result;

    public static function setUpBeforeClass(): void
    {
        $expected = json_decode(file_get_contents(ApiSurface::SNAPSHOT_PATH), true, 512, JSON_THROW_ON_ERROR);
        $actual   = json_decode(ApiSurface::encode(ApiSurface::build()), true, 512, JSON_THROW_ON_ERROR);

        self::$result = ApiDiff::compare($expected, $actual);
    }

    /**
     * Describes a list of changes, one per line.
     *
     * @param array<int, array{what: string, detail: string}> $changes
     */
    private static function describe(array $changes): string
    {
        return implode("\n", array_map(function ($c) {
            return "  {$c['what']} - {$c['detail']}";
        }, $changes));
    }

    public function testNoBreakingChanges(): void
    {
        $this->assertSame(
            [],
            self::$result['breaking'],
            "The plugin's API has breaking changes (removed or changed):\n" . self::describe(self::$result['breaking']) . "\n" . self::HINT
        );
    }

    /**
     * Additions never fail, but are listed, so it's clear when the snapshot is behind.
     */
    public function testAdditionsAreReported(): void
    {
        if (self::$result['additive']) {
            fwrite(STDERR, "\nAPI additions not yet in the snapshot (not a failure; run `composer update-api-snapshot` to record them):\n"
                . self::describe(self::$result['additive']) . "\n");
        }
        $this->addToAssertionCount(1);
    }
}
