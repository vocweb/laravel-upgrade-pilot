<?php

declare(strict_types=1);

namespace vocweb\UpgradePilot\Tests\Unit\Assistant\Steps;

use PHPUnit\Framework\TestCase;
use vocweb\UpgradePilot\Assistant\Contracts\TransformerInterface;
use vocweb\UpgradePilot\Assistant\DTOs\RollbackData;
use vocweb\UpgradePilot\Assistant\DTOs\StepCategory;
use vocweb\UpgradePilot\Assistant\DTOs\StepResult;
use vocweb\UpgradePilot\Assistant\DTOs\VerificationResult;
use vocweb\UpgradePilot\Assistant\Steps\TransformerStep;

class TransformerStepTest extends TestCase
{
    private function sampleChangeData(): array
    {
        return [
            'id' => 'kernel-to-bootstrap',
            'title' => 'Migrate HTTP Kernel to Bootstrap',
            'description' => 'Laravel 11 replaces the HTTP Kernel with a bootstrap file.',
            'severity' => 'critical',
        ];
    }

    private function createMockTransformer(): TransformerInterface
    {
        $transformer = $this->createMock(TransformerInterface::class);
        $transformer->method('id')->willReturn('kernel-bootstrap-transformer');
        $transformer->method('description')->willReturn('Transforms HTTP Kernel to bootstrap/app.php');
        $transformer->method('upgradeStep')->willReturn('kernel-to-bootstrap');

        return $transformer;
    }

    public function test_delegates_to_transformer(): void
    {
        $change = $this->sampleChangeData();
        $transformer = $this->createMock(TransformerInterface::class);
        $transformer->method('id')->willReturn('kernel-bootstrap-transformer');
        $transformer->method('description')->willReturn('Transforms HTTP Kernel');
        $transformer->method('upgradeStep')->willReturn('kernel-to-bootstrap');

        $expectedResult = new StepResult(
            stepId: 'kernel-to-bootstrap',
            category: StepCategory::Transformation,
            success: true,
            description: 'Transformed HTTP Kernel successfully',
            rollbackData: new RollbackData('file_backup', ['files' => ['app/Http/Kernel.php']]),
            filesModified: ['app/Http/Kernel.php', 'bootstrap/app.php'],
        );

        $transformer->expects($this->once())
            ->method('execute')
            ->with('/tmp/project')
            ->willReturn($expectedResult);

        $expectedVerification = new VerificationResult(
            stepId: 'kernel-to-bootstrap',
            passed: true,
            checks: ['syntax_valid'],
        );

        $transformer->expects($this->once())
            ->method('verify')
            ->with('/tmp/project')
            ->willReturn($expectedVerification);

        $rollbackData = new RollbackData('file_backup', ['files' => ['app/Http/Kernel.php']]);
        $transformer->expects($this->once())
            ->method('rollback')
            ->with('/tmp/project', $rollbackData)
            ->willReturn(true);

        $step = new TransformerStep($change, $transformer);

        // Test metadata
        $this->assertSame('kernel-to-bootstrap', $step->id());
        $this->assertSame('Migrate HTTP Kernel to Bootstrap', $step->title());
        $this->assertSame('Laravel 11 replaces the HTTP Kernel with a bootstrap file.', $step->description());
        $this->assertSame('critical', $step->severity());
        $this->assertSame(StepCategory::Transformation, $step->category());
        $this->assertSame('5-10 min', $step->estimatedEffort());

        // Test delegation
        $executeResult = $step->execute('/tmp/project');
        $this->assertTrue($executeResult->success);
        $this->assertSame('kernel-to-bootstrap', $executeResult->stepId);

        $verifyResult = $step->verify('/tmp/project');
        $this->assertTrue($verifyResult->passed);

        $rollbackResult = $step->rollback('/tmp/project', $rollbackData);
        $this->assertTrue($rollbackResult);
    }

    public function test_falls_back_to_transformer_for_description(): void
    {
        $change = [
            'id' => 'kernel-to-bootstrap',
            'title' => 'Migrate HTTP Kernel to Bootstrap',
            'severity' => 'critical',
            // No 'description' key
        ];

        $transformer = $this->createMockTransformer();
        $step = new TransformerStep($change, $transformer);

        $this->assertSame('Transforms HTTP Kernel to bootstrap/app.php', $step->description());
    }

    public function test_to_array_includes_transformer_id(): void
    {
        $change = $this->sampleChangeData();
        $transformer = $this->createMockTransformer();

        $step = new TransformerStep($change, $transformer);

        $array = $step->toArray();

        $this->assertSame('kernel-to-bootstrap', $array['id']);
        $this->assertSame('Migrate HTTP Kernel to Bootstrap', $array['title']);
        $this->assertSame('critical', $array['severity']);
        $this->assertSame('transformation', $array['category']);
        $this->assertSame('5-10 min', $array['estimated_effort']);
        $this->assertSame('kernel-bootstrap-transformer', $array['transformer_id']);
        $this->assertSame($change, $array['change_data']);
    }
}
