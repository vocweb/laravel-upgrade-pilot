<?php

namespace vocweb\UpgradePilot\Tests\Unit;

use Illuminate\Support\Collection;
use PHPUnit\Framework\TestCase;
use vocweb\UpgradePilot\Analysis\AnalysisResult;
use vocweb\UpgradePilot\Analysis\RiskCalculator;

class AnalysisTest extends TestCase
{
    protected RiskCalculator $calculator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->calculator = new RiskCalculator();
    }

    public function test_zero_risk_with_no_issues(): void
    {
        $score = $this->calculator->calculate(
            phpCompatible: true,
            breakingChanges: collect(),
            packageIssues: collect(),
            deprecations: collect(),
            versionGap: 1,
        );

        $this->assertEquals(0.0, $score);
    }

    public function test_php_incompatibility_adds_risk(): void
    {
        $score = $this->calculator->calculate(
            phpCompatible: false,
            breakingChanges: collect(),
            packageIssues: collect(),
            deprecations: collect(),
            versionGap: 1,
        );

        $this->assertEquals(3.0, $score);
    }

    public function test_high_severity_changes_increase_risk(): void
    {
        $changes = collect([
            ['severity' => 'high', 'auto_fix' => null],
            ['severity' => 'high', 'auto_fix' => null],
            ['severity' => 'high', 'auto_fix' => null],
        ]);

        $score = $this->calculator->calculate(
            phpCompatible: true,
            breakingChanges: $changes,
            packageIssues: collect(),
            deprecations: collect(),
            versionGap: 1,
        );

        $this->assertGreaterThan(2.0, $score);
    }

    public function test_version_gap_multiplier(): void
    {
        $changes = collect([
            ['severity' => 'medium', 'auto_fix' => null],
        ]);

        $scoreGap1 = $this->calculator->calculate(
            phpCompatible: true,
            breakingChanges: $changes,
            packageIssues: collect(),
            deprecations: collect(),
            versionGap: 1,
        );

        $scoreGap3 = $this->calculator->calculate(
            phpCompatible: true,
            breakingChanges: $changes,
            packageIssues: collect(),
            deprecations: collect(),
            versionGap: 3,
        );

        $this->assertGreaterThan($scoreGap1, $scoreGap3);
    }

    public function test_risk_level_labels(): void
    {
        $this->assertEquals('low', $this->calculator->getLevel(1.0));
        $this->assertEquals('low', $this->calculator->getLevel(3.0));
        $this->assertEquals('medium', $this->calculator->getLevel(4.0));
        $this->assertEquals('medium', $this->calculator->getLevel(6.0));
        $this->assertEquals('high', $this->calculator->getLevel(7.0));
        $this->assertEquals('critical', $this->calculator->getLevel(9.0));
    }

    public function test_auto_fixable_calculation(): void
    {
        $changes = collect([
            ['auto_fix' => ['type' => 'code_replace']],
            ['auto_fix' => ['type' => 'code_replace']],
            ['auto_fix' => null],
            ['auto_fix' => []],
        ]);

        $percent = $this->calculator->calculateAutoFixable($changes);
        $this->assertEquals(50.0, $percent); // 2 out of 4
    }

    public function test_auto_fixable_empty_returns_100(): void
    {
        $percent = $this->calculator->calculateAutoFixable(collect());
        $this->assertEquals(100.0, $percent);
    }

    public function test_max_risk_capped_at_10(): void
    {
        $changes = collect(array_fill(0, 20, ['severity' => 'high', 'auto_fix' => null]));
        $packages = collect(array_fill(0, 10, ['status' => 'incompatible']));

        $score = $this->calculator->calculate(
            phpCompatible: false,
            breakingChanges: $changes,
            packageIssues: $packages,
            deprecations: collect(),
            versionGap: 5,
        );

        $this->assertLessThanOrEqual(10.0, $score);
    }
}

class AnalysisResultTest extends TestCase
{
    public function test_severity_counts(): void
    {
        $result = new AnalysisResult(
            currentVersion: '11.0.0',
            currentMajor: 11,
            targetMajor: 12,
            phpVersion: '8.3.0',
            requiredPhpVersion: '8.2',
            phpCompatible: true,
            riskScore: 5.0,
            riskLevel: 'medium',
            breakingChanges: collect([
                ['severity' => 'high', 'id' => '1'],
                ['severity' => 'high', 'id' => '2'],
                ['severity' => 'medium', 'id' => '3'],
                ['severity' => 'low', 'id' => '4'],
            ]),
            packageIssues: collect(),
            deprecations: collect(),
            configDiffs: collect(),
            stats: ['total_breaking_changes' => 4],
            autoFixablePercent: 50.0,
            estimatedEffort: '2-5 hours',
            missingExtensions: [],
        );

        $this->assertEquals(2, $result->highSeverityCount());
        $this->assertEquals(1, $result->mediumSeverityCount());
        $this->assertEquals(1, $result->lowSeverityCount());
        $this->assertEquals(4, $result->totalIssues());
    }

    public function test_to_array(): void
    {
        $result = new AnalysisResult(
            currentVersion: '11.0.0',
            currentMajor: 11,
            targetMajor: 12,
            phpVersion: '8.3.0',
            requiredPhpVersion: '8.2',
            phpCompatible: true,
            riskScore: 3.5,
            riskLevel: 'medium',
            breakingChanges: collect(),
            packageIssues: collect(),
            deprecations: collect(),
            configDiffs: collect(),
            stats: [],
            autoFixablePercent: 80.0,
            estimatedEffort: '1-2 hours',
            missingExtensions: [],
        );

        $array = $result->toArray();

        $this->assertArrayHasKey('risk_score', $array);
        $this->assertArrayHasKey('risk_level', $array);
        $this->assertEquals(3.5, $array['risk_score']);
        $this->assertEquals('medium', $array['risk_level']);
    }
}
