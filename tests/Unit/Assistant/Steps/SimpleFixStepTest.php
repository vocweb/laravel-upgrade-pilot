<?php

declare(strict_types=1);

namespace vocweb\UpgradePilot\Tests\Unit\Assistant\Steps;

use PHPUnit\Framework\TestCase;
use vocweb\UpgradePilot\Assistant\DTOs\StepCategory;
use vocweb\UpgradePilot\Assistant\Steps\SimpleFixStep;

class SimpleFixStepTest extends TestCase
{
    private function sampleChangeData(): array
    {
        return [
            'id' => 'composer-update-sanctum',
            'title' => 'Update laravel/sanctum constraint',
            'description' => 'Laravel Sanctum 4.x requires an updated constraint.',
            'severity' => 'high',
            'auto_fix' => [
                'type' => 'composer_update',
                'package' => 'laravel/sanctum',
                'constraint' => '^4.0',
            ],
            'matched_files' => ['composer.json'],
        ];
    }

    public function test_creates_from_breaking_change(): void
    {
        $change = $this->sampleChangeData();
        $step = SimpleFixStep::fromBreakingChange($change);

        $this->assertSame('composer-update-sanctum', $step->id());
        $this->assertSame('Update laravel/sanctum constraint', $step->title());
        $this->assertSame('Laravel Sanctum 4.x requires an updated constraint.', $step->description());
        $this->assertSame('high', $step->severity());
        $this->assertSame(StepCategory::SimpleFix, $step->category());
        $this->assertSame('< 1 min', $step->estimatedEffort());
    }

    public function test_execute_delegates_to_fixer_engine(): void
    {
        $tmpDir = sys_get_temp_dir() . '/simple_fix_test_' . uniqid();
        mkdir($tmpDir, 0755, true);

        $composerJson = [
            'require' => [
                'laravel/sanctum' => '^3.0',
            ],
        ];
        file_put_contents(
            $tmpDir . '/composer.json',
            json_encode($composerJson, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n",
        );

        $change = $this->sampleChangeData();
        $step = SimpleFixStep::fromBreakingChange($change);

        $result = $step->execute($tmpDir);

        $this->assertTrue($result->success);
        $this->assertSame('composer-update-sanctum', $result->stepId);
        $this->assertSame(StepCategory::SimpleFix, $result->category);
        $this->assertContains('composer.json', $result->filesModified);

        // Verify the file was actually updated
        $updated = json_decode(file_get_contents($tmpDir . '/composer.json'), true);
        $this->assertSame('^4.0', $updated['require']['laravel/sanctum']);

        // Cleanup
        unlink($tmpDir . '/composer.json');
        rmdir($tmpDir);
    }

    public function test_execute_handles_fixer_failure(): void
    {
        $tmpDir = sys_get_temp_dir() . '/simple_fix_fail_' . uniqid();
        mkdir($tmpDir, 0755, true);

        // No composer.json -> fixer will fail
        $change = $this->sampleChangeData();
        $step = SimpleFixStep::fromBreakingChange($change);

        $result = $step->execute($tmpDir);

        $this->assertFalse($result->success);
        $this->assertSame('composer-update-sanctum', $result->stepId);
        $this->assertNotNull($result->error);

        // Cleanup
        rmdir($tmpDir);
    }

    public function test_to_array_and_serialization(): void
    {
        $change = $this->sampleChangeData();
        $step = SimpleFixStep::fromBreakingChange($change);

        $array = $step->toArray();

        $this->assertSame('composer-update-sanctum', $array['id']);
        $this->assertSame('Update laravel/sanctum constraint', $array['title']);
        $this->assertSame('high', $array['severity']);
        $this->assertSame('simple_fix', $array['category']);
        $this->assertSame('< 1 min', $array['estimated_effort']);
        $this->assertSame($change, $array['change_data']);
    }

    public function test_verify_runs_syntax_check(): void
    {
        $tmpDir = sys_get_temp_dir() . '/simple_fix_verify_' . uniqid();
        mkdir($tmpDir, 0755, true);

        // Change with matched PHP files that don't exist -> verify should still work gracefully
        $change = $this->sampleChangeData();
        $change['matched_files'] = [];
        $step = SimpleFixStep::fromBreakingChange($change);

        $result = $step->verify($tmpDir);

        $this->assertTrue($result->passed);
        $this->assertSame('composer-update-sanctum', $result->stepId);

        // Cleanup
        rmdir($tmpDir);
    }

    public function test_rollback_returns_false(): void
    {
        $change = $this->sampleChangeData();
        $step = SimpleFixStep::fromBreakingChange($change);

        $rollbackData = new \vocweb\UpgradePilot\Assistant\DTOs\RollbackData('none', []);
        $this->assertFalse($step->rollback('/tmp', $rollbackData));
    }
}
