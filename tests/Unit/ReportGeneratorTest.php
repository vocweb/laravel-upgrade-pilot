<?php

declare(strict_types=1);

namespace vocweb\UpgradePilot\Tests\Unit;

use PHPUnit\Framework\TestCase;
use vocweb\UpgradePilot\Analysis\AnalysisResult;
use vocweb\UpgradePilot\Report\ReportGenerator;

class ReportGeneratorTest extends TestCase
{
    protected ReportGenerator $generator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->generator = new ReportGenerator();
    }

    protected function makeResult(array $overrides = []): AnalysisResult
    {
        return new AnalysisResult(
            currentVersion: $overrides['currentVersion'] ?? '11.0.0',
            currentMajor: $overrides['currentMajor'] ?? 11,
            targetMajor: $overrides['targetMajor'] ?? 12,
            phpVersion: $overrides['phpVersion'] ?? '8.3.0',
            requiredPhpVersion: $overrides['requiredPhpVersion'] ?? '8.2',
            phpCompatible: $overrides['phpCompatible'] ?? true,
            riskScore: $overrides['riskScore'] ?? 3.5,
            riskLevel: $overrides['riskLevel'] ?? 'medium',
            breakingChanges: $overrides['breakingChanges'] ?? collect([
                [
                    'id' => 'test-change',
                    'severity' => 'high',
                    'title' => 'Test Breaking Change',
                    'description' => 'A test breaking change',
                    'match_count' => 2,
                    'matched_files' => [['file' => 'app/Models/User.php', 'matches' => []]],
                    'auto_fix' => ['type' => 'code_replace'],
                ],
            ]),
            packageIssues: $overrides['packageIssues'] ?? collect(),
            deprecations: $overrides['deprecations'] ?? collect(),
            configDiffs: $overrides['configDiffs'] ?? collect(),
            stats: $overrides['stats'] ?? ['total_breaking_changes' => 1],
            autoFixablePercent: $overrides['autoFixablePercent'] ?? 50.0,
            estimatedEffort: $overrides['estimatedEffort'] ?? '2-5 hours',
            missingExtensions: $overrides['missingExtensions'] ?? [],
        );
    }

    public function test_to_json_returns_valid_json(): void
    {
        $result = $this->makeResult();
        $json = $this->generator->toJson($result);

        $decoded = json_decode($json, true);
        $this->assertNotNull($decoded);
        $this->assertEquals(11, $decoded['current_major']);
        $this->assertEquals(12, $decoded['target_major']);
        $this->assertEquals('medium', $decoded['risk_level']);
    }

    public function test_to_markdown_contains_sections(): void
    {
        $result = $this->makeResult();
        $md = $this->generator->toMarkdown($result);

        $this->assertStringContainsString('# Laravel Upgrade Pilot', $md);
        $this->assertStringContainsString('## Overview', $md);
        $this->assertStringContainsString('Laravel 11.0.0', $md);
        $this->assertStringContainsString('3.5/10', $md);
        $this->assertStringContainsString('Test Breaking Change', $md);
    }

    public function test_to_markdown_with_empty_changes(): void
    {
        $result = $this->makeResult([
            'breakingChanges' => collect(),
            'riskScore' => 0.0,
            'riskLevel' => 'low',
        ]);
        $md = $this->generator->toMarkdown($result);

        $this->assertStringContainsString('## Overview', $md);
        $this->assertStringNotContainsString('## Breaking Changes', $md);
    }

    public function test_to_html_returns_valid_html(): void
    {
        $result = $this->makeResult();
        $html = $this->generator->toHtml($result);

        $this->assertStringContainsString('<!DOCTYPE html>', $html);
        $this->assertStringContainsString('Laravel Upgrade Pilot', $html);
        $this->assertStringContainsString('Test Breaking Change', $html);
        $this->assertStringContainsString('</html>', $html);
    }

    public function test_to_html_risk_colors(): void
    {
        $lowResult = $this->makeResult(['riskLevel' => 'low', 'riskScore' => 1.0]);
        $criticalResult = $this->makeResult(['riskLevel' => 'critical', 'riskScore' => 9.5]);

        $lowHtml = $this->generator->toHtml($lowResult);
        $criticalHtml = $this->generator->toHtml($criticalResult);

        $this->assertStringContainsString('#22c55e', $lowHtml); // green
        $this->assertStringContainsString('#dc2626', $criticalHtml); // red
    }
}
