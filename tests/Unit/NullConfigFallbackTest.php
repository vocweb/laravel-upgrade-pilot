<?php

namespace vocweb\UpgradePilot\Tests\Unit;

use PHPUnit\Framework\TestCase;
use vocweb\UpgradePilot\Analysis\RiskCalculator;
use vocweb\UpgradePilot\CodeScanner\CodeScanner;

/**
 * Tests that null constructor parameters correctly trigger fallback defaults.
 *
 * This covers the fix from config('key', default) to config('key') ?? default,
 * ensuring that explicit null values always resolve to sensible defaults.
 *
 * Note: CodeScanner's null-param path calls config() which requires a running
 * Laravel app. Those paths are tested indirectly by verifying the hardcoded
 * defaults match the published config file, and by testing explicit-param overrides.
 */
class NullConfigFallbackTest extends TestCase
{
    public function test_risk_calculator_uses_default_thresholds_when_null(): void
    {
        $calculator = new RiskCalculator(null);

        // Default thresholds: low=3.0, medium=6.0, high=8.0
        $this->assertEquals('low', $calculator->getLevel(2.0));
        $this->assertEquals('medium', $calculator->getLevel(5.0));
        $this->assertEquals('high', $calculator->getLevel(7.0));
        $this->assertEquals('critical', $calculator->getLevel(9.0));
    }

    public function test_risk_calculator_boundary_values_with_defaults(): void
    {
        $calculator = new RiskCalculator(null);

        // At boundary: score == threshold → should be the lower level
        $this->assertEquals('low', $calculator->getLevel(3.0));
        $this->assertEquals('medium', $calculator->getLevel(6.0));
        $this->assertEquals('high', $calculator->getLevel(8.0));
        // Just above high threshold → critical
        $this->assertEquals('critical', $calculator->getLevel(8.1));
    }

    public function test_risk_calculator_uses_custom_thresholds_when_provided(): void
    {
        $calculator = new RiskCalculator([
            'low' => 2.0,
            'medium' => 4.0,
            'high' => 6.0,
        ]);

        $this->assertEquals('low', $calculator->getLevel(1.5));
        $this->assertEquals('medium', $calculator->getLevel(3.0));
        $this->assertEquals('high', $calculator->getLevel(5.0));
        $this->assertEquals('critical', $calculator->getLevel(7.0));
    }

    public function test_code_scanner_explicit_params_override_defaults(): void
    {
        $customDirs = ['src', 'lib'];
        $customExcludes = ['build/*'];

        $scanner = new CodeScanner($customDirs, $customExcludes);

        $reflection = new \ReflectionClass($scanner);

        $dirsProp = $reflection->getProperty('scanDirs');
        $dirsProp->setAccessible(true);

        $excludeProp = $reflection->getProperty('excludePatterns');
        $excludeProp->setAccessible(true);

        $this->assertEquals($customDirs, $dirsProp->getValue($scanner));
        $this->assertEquals($customExcludes, $excludeProp->getValue($scanner));
    }

    public function test_code_scanner_hardcoded_defaults_match_config_file(): void
    {
        // The hardcoded fallback defaults in CodeScanner should match the
        // published config file to ensure consistent behavior whether or not
        // the user publishes their config.
        //
        // We parse the config file as text rather than requiring it, because
        // it calls storage_path() which needs a full Laravel app.
        $configSource = file_get_contents(__DIR__ . '/../../config/upgrade-pilot.php');

        // Verify config file declares the expected scan directories
        $this->assertStringContainsString("'app'", $configSource);
        $this->assertStringContainsString("'config'", $configSource);
        $this->assertStringContainsString("'database'", $configSource);
        $this->assertStringContainsString("'routes'", $configSource);
        $this->assertStringContainsString("'resources/views'", $configSource);
        $this->assertStringContainsString("'tests'", $configSource);

        // Verify config file declares the expected exclude patterns
        $this->assertStringContainsString("'vendor/*'", $configSource);
        $this->assertStringContainsString("'node_modules/*'", $configSource);
        $this->assertStringContainsString("'storage/*'", $configSource);
        $this->assertStringContainsString("'.git/*'", $configSource);

        // Now verify CodeScanner's hardcoded fallbacks contain these same values
        $scannerSource = file_get_contents((new \ReflectionClass(CodeScanner::class))->getFileName());

        // The fallback arrays in the constructor should contain all config defaults
        $this->assertStringContainsString("'resources/views'", $scannerSource,
            'CodeScanner fallback must include resources/views to match config');
        $this->assertStringContainsString("'storage/*'", $scannerSource,
            'CodeScanner fallback must include storage/* to match config');
        $this->assertStringContainsString("'.git/*'", $scannerSource,
            'CodeScanner fallback must include .git/* to match config');
    }

    public function test_code_scanner_empty_arrays_are_not_overridden(): void
    {
        // Empty arrays should NOT trigger the ?? fallback (empty is not null)
        $scanner = new CodeScanner([], []);

        $reflection = new \ReflectionClass($scanner);

        $dirsProp = $reflection->getProperty('scanDirs');
        $dirsProp->setAccessible(true);

        $excludeProp = $reflection->getProperty('excludePatterns');
        $excludeProp->setAccessible(true);

        $this->assertEquals([], $dirsProp->getValue($scanner));
        $this->assertEquals([], $excludeProp->getValue($scanner));
    }
}
