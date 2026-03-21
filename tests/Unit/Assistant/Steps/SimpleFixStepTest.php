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
        // Use a code_replace type instead of composer_update for unit testing
        // since composer_update now runs actual `composer require` commands
        $change = [
            'id' => 'dispatch-now',
            'title' => 'Replace dispatchNow',
            'description' => 'Use dispatchSync instead.',
            'severity' => 'medium',
            'auto_fix' => [
                'type' => 'code_replace',
                'search' => 'dispatchNow(',
                'replace' => 'dispatchSync(',
            ],
            'matched_files' => [
                [
                    'file' => 'app/Jobs/Test.php',
                    'matches' => [['line' => 5, 'pattern' => 'dispatchNow(', 'match' => 'dispatchNow(']],
                ],
            ],
            'match_count' => 1,
        ];

        $tmpDir = sys_get_temp_dir() . '/simple_fix_test_' . uniqid();
        mkdir($tmpDir . '/app/Jobs', 0755, true);
        file_put_contents($tmpDir . '/app/Jobs/Test.php', '<?php ProcessOrder::dispatchNow($order);');

        $step = SimpleFixStep::fromBreakingChange($change);
        $result = $step->execute($tmpDir);

        $this->assertTrue($result->success);
        $this->assertSame('dispatch-now', $result->stepId);
        $this->assertSame(StepCategory::SimpleFix, $result->category);

        // Verify the file was actually updated
        $content = file_get_contents($tmpDir . '/app/Jobs/Test.php');
        $this->assertStringContainsString('dispatchSync(', $content);
        $this->assertStringNotContainsString('dispatchNow(', $content);

        // Cleanup
        unlink($tmpDir . '/app/Jobs/Test.php');
        rmdir($tmpDir . '/app/Jobs');
        rmdir($tmpDir . '/app');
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
