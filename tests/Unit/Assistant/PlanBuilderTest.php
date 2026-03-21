<?php

declare(strict_types=1);

namespace vocweb\UpgradePilot\Tests\Unit\Assistant;

use PHPUnit\Framework\TestCase;
use vocweb\UpgradePilot\Analysis\AnalysisResult;
use vocweb\UpgradePilot\Assistant\Contracts\TransformerInterface;
use vocweb\UpgradePilot\Assistant\DTOs\StepCategory;
use vocweb\UpgradePilot\Assistant\PlanBuilder;
use vocweb\UpgradePilot\Assistant\Steps\ManualStep;
use vocweb\UpgradePilot\Assistant\Steps\SimpleFixStep;
use vocweb\UpgradePilot\Assistant\Steps\TransformerStep;
use vocweb\UpgradePilot\Assistant\TransformerRegistry;

class PlanBuilderTest extends TestCase
{
    public function test_build_creates_three_phases(): void
    {
        $registry = new TransformerRegistry();

        $transformer = $this->createMock(TransformerInterface::class);
        $transformer->method('id')->willReturn('kernel-bootstrap');

        $registry->register($transformer);

        $result = $this->makeAnalysisResult([
            [
                'id' => 'simple-change',
                'title' => 'Simple fix change',
                'description' => 'Auto-fixable change',
                'severity' => 'medium',
                'auto_fix' => ['type' => 'regex', 'search' => '/old/', 'replace' => 'new'],
            ],
            [
                'id' => 'transformer-change',
                'title' => 'Transformer change',
                'description' => 'Needs transformer',
                'severity' => 'high',
                'transformer' => 'kernel-bootstrap',
            ],
            [
                'id' => 'manual-change',
                'title' => 'Manual change',
                'description' => 'Needs manual work',
                'severity' => 'low',
                'manual_steps' => ['Step 1', 'Step 2'],
            ],
        ]);

        $builder = new PlanBuilder($registry);
        $plan = $builder->build($result, '/tmp/project');

        $this->assertArrayHasKey('simple_fix', $plan->phases);
        $this->assertArrayHasKey('transformation', $plan->phases);
        $this->assertArrayHasKey('manual', $plan->phases);

        $this->assertCount(1, $plan->phases['simple_fix']);
        $this->assertCount(1, $plan->phases['transformation']);
        $this->assertCount(1, $plan->phases['manual']);

        $this->assertInstanceOf(SimpleFixStep::class, $plan->phases['simple_fix'][0]);
        $this->assertInstanceOf(TransformerStep::class, $plan->phases['transformation'][0]);
        $this->assertInstanceOf(ManualStep::class, $plan->phases['manual'][0]);

        $this->assertSame(3, $plan->totalSteps);
        $this->assertSame(2, $plan->autoFixableSteps);
        $this->assertSame('1-2 hours', $plan->estimatedTotalEffort);
        $this->assertSame('10.48.4', $plan->fromVersion);
        $this->assertSame('11', $plan->toVersion);
    }

    public function test_simple_fixes_ordered_by_severity(): void
    {
        $registry = new TransformerRegistry();

        $result = $this->makeAnalysisResult([
            [
                'id' => 'low-fix',
                'title' => 'Low severity fix',
                'description' => 'Low',
                'severity' => 'low',
                'auto_fix' => ['type' => 'regex', 'search' => '/a/', 'replace' => 'b'],
            ],
            [
                'id' => 'high-fix',
                'title' => 'High severity fix',
                'description' => 'High',
                'severity' => 'high',
                'auto_fix' => ['type' => 'regex', 'search' => '/c/', 'replace' => 'd'],
            ],
            [
                'id' => 'medium-fix',
                'title' => 'Medium severity fix',
                'description' => 'Medium',
                'severity' => 'medium',
                'auto_fix' => ['type' => 'regex', 'search' => '/e/', 'replace' => 'f'],
            ],
        ]);

        $builder = new PlanBuilder($registry);
        $plan = $builder->build($result, '/tmp/project');

        $simpleFixSteps = $plan->phases['simple_fix'];

        $this->assertCount(3, $simpleFixSteps);
        $this->assertSame('high-fix', $simpleFixSteps[0]->id());
        $this->assertSame('medium-fix', $simpleFixSteps[1]->id());
        $this->assertSame('low-fix', $simpleFixSteps[2]->id());
    }

    public function test_transformer_reference_creates_transformer_step(): void
    {
        $registry = new TransformerRegistry();

        $transformer = $this->createMock(TransformerInterface::class);
        $transformer->method('id')->willReturn('my-transformer');

        $registry->register($transformer);

        $result = $this->makeAnalysisResult([
            [
                'id' => 'transformer-ref',
                'title' => 'Uses transformer',
                'description' => 'Change that references a transformer',
                'severity' => 'high',
                'transformer' => 'my-transformer',
            ],
        ]);

        $builder = new PlanBuilder($registry);
        $plan = $builder->build($result, '/tmp/project');

        $this->assertCount(1, $plan->phases['transformation']);
        $this->assertEmpty($plan->phases['simple_fix']);
        $this->assertEmpty($plan->phases['manual']);

        $step = $plan->phases['transformation'][0];
        $this->assertInstanceOf(TransformerStep::class, $step);
        $this->assertSame('transformer-ref', $step->id());
        $this->assertSame(StepCategory::Transformation, $step->category());
    }

    public function test_empty_analysis_produces_empty_plan(): void
    {
        $registry = new TransformerRegistry();

        $result = $this->makeAnalysisResult([]);

        $builder = new PlanBuilder($registry);
        $plan = $builder->build($result, '/tmp/project');

        $this->assertEmpty($plan->phases['simple_fix']);
        $this->assertEmpty($plan->phases['transformation']);
        $this->assertEmpty($plan->phases['manual']);
        $this->assertSame(0, $plan->totalSteps);
        $this->assertSame(0, $plan->autoFixableSteps);
    }

    public function test_advisory_detection_type_creates_manual_step(): void
    {
        $registry = new TransformerRegistry();

        $result = $this->makeAnalysisResult([
            [
                'id' => 'advisory-change',
                'title' => 'Advisory change',
                'description' => 'Advisory only',
                'severity' => 'low',
                'detection' => ['type' => 'advisory'],
            ],
        ]);

        $builder = new PlanBuilder($registry);
        $plan = $builder->build($result, '/tmp/project');

        $this->assertCount(1, $plan->phases['manual']);
        $this->assertInstanceOf(ManualStep::class, $plan->phases['manual'][0]);
    }

    public function test_match_count_without_auto_fix_creates_manual_step(): void
    {
        $registry = new TransformerRegistry();

        $result = $this->makeAnalysisResult([
            [
                'id' => 'matched-change',
                'title' => 'Matched without fix',
                'description' => 'Has matches but no auto fix',
                'severity' => 'medium',
                'match_count' => 3,
            ],
        ]);

        $builder = new PlanBuilder($registry);
        $plan = $builder->build($result, '/tmp/project');

        $this->assertCount(1, $plan->phases['manual']);
        $this->assertInstanceOf(ManualStep::class, $plan->phases['manual'][0]);
    }

    public function test_unregistered_transformer_falls_through_to_next_classification(): void
    {
        $registry = new TransformerRegistry();

        $result = $this->makeAnalysisResult([
            [
                'id' => 'missing-transformer',
                'title' => 'References missing transformer',
                'description' => 'Transformer not in registry',
                'severity' => 'high',
                'transformer' => 'nonexistent-transformer',
                'manual_steps' => ['Do it manually'],
            ],
        ]);

        $builder = new PlanBuilder($registry);
        $plan = $builder->build($result, '/tmp/project');

        // Should fall through: transformer not found, no auto_fix, but has manual_steps
        $this->assertEmpty($plan->phases['transformation']);
        $this->assertCount(1, $plan->phases['manual']);
    }

    public function test_manual_auto_fix_type_creates_manual_step(): void
    {
        $registry = new TransformerRegistry();

        $result = $this->makeAnalysisResult([
            [
                'id' => 'manual-auto-fix',
                'title' => 'Manual auto fix type',
                'description' => 'auto_fix type is manual',
                'severity' => 'medium',
                'auto_fix' => ['type' => 'manual'],
                'manual_steps' => ['Do this manually'],
            ],
        ]);

        $builder = new PlanBuilder($registry);
        $plan = $builder->build($result, '/tmp/project');

        $this->assertEmpty($plan->phases['simple_fix']);
        $this->assertCount(1, $plan->phases['manual']);
    }

    private function makeAnalysisResult(array $breakingChanges): AnalysisResult
    {
        return new AnalysisResult(
            currentVersion: '10.48.4',
            currentMajor: 10,
            targetMajor: 11,
            phpVersion: '8.2.0',
            requiredPhpVersion: '8.2',
            phpCompatible: true,
            riskScore: 5.0,
            riskLevel: 'medium',
            breakingChanges: collect($breakingChanges),
            packageIssues: collect([]),
            deprecations: collect([]),
            configDiffs: collect([]),
            stats: [],
            autoFixablePercent: 50.0,
            estimatedEffort: '1-2 hours',
            missingExtensions: [],
        );
    }
}
