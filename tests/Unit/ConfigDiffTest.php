<?php

declare(strict_types=1);

namespace vocweb\UpgradePilot\Tests\Unit;

use PHPUnit\Framework\TestCase;
use vocweb\UpgradePilot\ConfigDiff\DiffFormatter;

class ConfigDiffTest extends TestCase
{
    public function test_diff_formatter_added_keys(): void
    {
        $formatter = new DiffFormatter();
        $diffs = [
            ['key' => 'maintenance.driver', 'type' => 'added', 'old' => null, 'new' => 'file'],
        ];

        $output = $formatter->format($diffs, 'config/app.php');
        $this->assertStringContainsString('+ maintenance.driver', $output);
    }

    public function test_diff_formatter_removed_keys(): void
    {
        $formatter = new DiffFormatter();
        $diffs = [
            ['key' => 'deprecated_setting', 'type' => 'removed', 'old' => true, 'new' => null],
        ];

        $output = $formatter->format($diffs, 'config/app.php');
        $this->assertStringContainsString('- deprecated_setting', $output);
    }

    public function test_diff_formatter_empty_diffs(): void
    {
        $formatter = new DiffFormatter();
        $output = $formatter->format([], 'config/app.php');
        $this->assertStringContainsString('No differences', $output);
    }

    public function test_diff_formatter_format_values(): void
    {
        $formatter = new DiffFormatter();
        $diffs = [
            ['key' => 'bool_key', 'type' => 'changed', 'old' => false, 'new' => true],
            ['key' => 'null_key', 'type' => 'added', 'old' => null, 'new' => null],
            ['key' => 'array_key', 'type' => 'added', 'old' => null, 'new' => ['a', 'b']],
        ];

        $output = $formatter->format($diffs, 'config/test.php');
        $this->assertStringContainsString('false', $output);
        $this->assertStringContainsString('true', $output);
        $this->assertStringContainsString('null', $output);
    }
}
