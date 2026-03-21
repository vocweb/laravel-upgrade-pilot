<?php

declare(strict_types=1);

namespace vocweb\UpgradePilot\Tests\Unit\Assistant\Steps;

use PHPUnit\Framework\TestCase;
use vocweb\UpgradePilot\Assistant\DTOs\RollbackData;
use vocweb\UpgradePilot\Assistant\DTOs\StepCategory;
use vocweb\UpgradePilot\Assistant\Steps\ManualStep;

class ManualStepTest extends TestCase
{
    private function sampleChangeData(): array
    {
        return [
            'id' => 'review-custom-casts',
            'title' => 'Review Custom Casts',
            'description' => 'Custom cast classes may need updates for Laravel 11.',
            'severity' => 'medium',
            'manual_steps' => [
                'Review all custom cast classes in app/Casts/',
                'Ensure they implement the new CastsAttributes interface',
                'Update return types to match new signatures',
            ],
        ];
    }

    public function test_creates_from_breaking_change(): void
    {
        $change = $this->sampleChangeData();
        $step = ManualStep::fromBreakingChange($change);

        $this->assertSame('review-custom-casts', $step->id());
        $this->assertSame('Review Custom Casts', $step->title());
        $this->assertSame('Custom cast classes may need updates for Laravel 11.', $step->description());
        $this->assertSame('medium', $step->severity());
        $this->assertSame(StepCategory::Manual, $step->category());
        $this->assertSame('5-15 min', $step->estimatedEffort());
    }

    public function test_execute_returns_guidance_only(): void
    {
        $change = $this->sampleChangeData();
        $step = ManualStep::fromBreakingChange($change);

        $result = $step->execute('/tmp/project');

        $this->assertTrue($result->success);
        $this->assertSame('review-custom-casts', $result->stepId);
        $this->assertSame(StepCategory::Manual, $result->category);
        $this->assertSame([], $result->filesModified);
        $this->assertSame('none', $result->rollbackData->strategy);

        // Description should contain the manual steps
        $this->assertStringContainsString('Review all custom cast classes', $result->description);
        $this->assertStringContainsString('Ensure they implement the new CastsAttributes interface', $result->description);
        $this->assertStringContainsString('Update return types to match new signatures', $result->description);
    }

    public function test_manual_steps_included_in_description(): void
    {
        $change = $this->sampleChangeData();
        $step = ManualStep::fromBreakingChange($change);

        $result = $step->execute('/tmp/project');

        // Each manual step should be in the description
        foreach ($change['manual_steps'] as $manualStep) {
            $this->assertStringContainsString($manualStep, $result->description);
        }
    }

    public function test_execute_without_manual_steps(): void
    {
        $change = [
            'id' => 'check-deprecations',
            'title' => 'Check Deprecation Warnings',
            'description' => 'Review deprecation warnings in your application.',
            'severity' => 'low',
        ];

        $step = ManualStep::fromBreakingChange($change);
        $result = $step->execute('/tmp/project');

        $this->assertTrue($result->success);
        $this->assertStringContainsString('Review deprecation warnings', $result->description);
    }

    public function test_verify_returns_passed_with_warning(): void
    {
        $change = $this->sampleChangeData();
        $step = ManualStep::fromBreakingChange($change);

        $result = $step->verify('/tmp/project');

        $this->assertTrue($result->passed);
        $this->assertSame('review-custom-casts', $result->stepId);
        $this->assertContains('This step requires manual verification.', $result->warnings);
    }

    public function test_rollback_returns_true(): void
    {
        $change = $this->sampleChangeData();
        $step = ManualStep::fromBreakingChange($change);

        $rollbackData = new RollbackData('none', []);
        $this->assertTrue($step->rollback('/tmp/project', $rollbackData));
    }

    public function test_to_array_includes_manual_steps(): void
    {
        $change = $this->sampleChangeData();
        $step = ManualStep::fromBreakingChange($change);

        $array = $step->toArray();

        $this->assertSame('review-custom-casts', $array['id']);
        $this->assertSame('Review Custom Casts', $array['title']);
        $this->assertSame('medium', $array['severity']);
        $this->assertSame('manual', $array['category']);
        $this->assertSame('5-15 min', $array['estimated_effort']);
        $this->assertSame([
            'Review all custom cast classes in app/Casts/',
            'Ensure they implement the new CastsAttributes interface',
            'Update return types to match new signatures',
        ], $array['manual_steps']);
        $this->assertSame($change, $array['change_data']);
    }
}
