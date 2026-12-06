<?php

declare(strict_types=1);

namespace Tests;

final class HistoricalQaScriptMatrixTest extends TestCase
{
    public function test_matrix_covers_every_historical_script_and_links_existing_feature_suites(): void
    {
        $handoff = file_get_contents(base_path('docs/project/handoffs/2026-12-04-P05-02-qa-isolation.md'));
        preg_match_all('/^\| (dev-[a-z0-9-]+\.cjs) \|/m', $handoff, $matches);
        $expected = array_values(array_unique($matches[1]));
        $matrix = json_decode(file_get_contents(base_path('scripts/historical-qa-script-matrix.json')), true, 512, JSON_THROW_ON_ERROR);
        $actual = array_keys($matrix);
        sort($expected);
        sort($actual);
        $this->assertCount(22, $expected);
        $this->assertSame($expected, $actual);
        foreach ($matrix as $script => $entry) {
            $this->assertFileExists(base_path('scripts/'.$script));
            $this->assertNotEmpty($entry['browser']);
            $this->assertContains($entry['minimum'], [3,9]);
            $this->assertNotEmpty($entry['feature']);
            foreach ($entry['feature'] as $suite) {
                $class = 'Tests\\'.$suite;
                $this->assertTrue(class_exists($class), $suite);
                $this->assertTrue(is_subclass_of($class, TestCase::class), $suite);
                $this->assertNotEmpty(array_filter(get_class_methods($class), fn ($method) => str_starts_with($method, 'test_')), $suite);
            }
        }
    }
}
