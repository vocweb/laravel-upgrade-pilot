<?php

declare(strict_types=1);

namespace vocweb\UpgradePilot\Tests\Unit\Assistant;

use PHPUnit\Framework\TestCase;
use vocweb\UpgradePilot\Assistant\DTOs\RollbackData;
use vocweb\UpgradePilot\Assistant\DTOs\SessionProgress;
use vocweb\UpgradePilot\Assistant\DTOs\SessionStatus;
use vocweb\UpgradePilot\Assistant\DTOs\StepCategory;
use vocweb\UpgradePilot\Assistant\DTOs\StepResult;
use vocweb\UpgradePilot\Assistant\DTOs\VerificationResult;

class DTOsTest extends TestCase
{
    // ── StepCategory ────────────────────────────────────────────────

    public function test_step_category_has_expected_values(): void
    {
        $this->assertSame('simple_fix', StepCategory::SimpleFix->value);
        $this->assertSame('transformation', StepCategory::Transformation->value);
        $this->assertSame('manual', StepCategory::Manual->value);
    }

    public function test_step_category_from_string(): void
    {
        $this->assertSame(StepCategory::SimpleFix, StepCategory::from('simple_fix'));
        $this->assertSame(StepCategory::Transformation, StepCategory::from('transformation'));
        $this->assertSame(StepCategory::Manual, StepCategory::from('manual'));
    }

    public function test_step_category_try_from_invalid_returns_null(): void
    {
        $this->assertNull(StepCategory::tryFrom('invalid'));
    }

    public function test_step_category_cases(): void
    {
        $cases = StepCategory::cases();
        $this->assertCount(3, $cases);
    }

    // ── SessionStatus ───────────────────────────────────────────────

    public function test_session_status_has_expected_values(): void
    {
        $this->assertSame('pending', SessionStatus::Pending->value);
        $this->assertSame('in_progress', SessionStatus::InProgress->value);
        $this->assertSame('paused', SessionStatus::Paused->value);
        $this->assertSame('completed', SessionStatus::Completed->value);
        $this->assertSame('failed', SessionStatus::Failed->value);
    }

    public function test_session_status_from_string(): void
    {
        $this->assertSame(SessionStatus::Pending, SessionStatus::from('pending'));
        $this->assertSame(SessionStatus::InProgress, SessionStatus::from('in_progress'));
        $this->assertSame(SessionStatus::Paused, SessionStatus::from('paused'));
        $this->assertSame(SessionStatus::Completed, SessionStatus::from('completed'));
        $this->assertSame(SessionStatus::Failed, SessionStatus::from('failed'));
    }

    public function test_session_status_try_from_invalid_returns_null(): void
    {
        $this->assertNull(SessionStatus::tryFrom('unknown'));
    }

    public function test_session_status_cases(): void
    {
        $cases = SessionStatus::cases();
        $this->assertCount(5, $cases);
    }

    // ── RollbackData ────────────────────────────────────────────────

    public function test_rollback_data_construction(): void
    {
        $rollback = new RollbackData(
            strategy: 'git_stash',
            metadata: ['branch' => 'main', 'commit' => 'abc123'],
        );

        $this->assertSame('git_stash', $rollback->strategy);
        $this->assertSame(['branch' => 'main', 'commit' => 'abc123'], $rollback->metadata);
    }

    public function test_rollback_data_default_metadata(): void
    {
        $rollback = new RollbackData(strategy: 'file_backup');

        $this->assertSame('file_backup', $rollback->strategy);
        $this->assertSame([], $rollback->metadata);
    }

    public function test_rollback_data_to_array(): void
    {
        $rollback = new RollbackData(
            strategy: 'git_stash',
            metadata: ['branch' => 'main'],
        );

        $this->assertSame([
            'strategy' => 'git_stash',
            'metadata' => ['branch' => 'main'],
        ], $rollback->toArray());
    }

    public function test_rollback_data_from_array(): void
    {
        $rollback = RollbackData::fromArray([
            'strategy' => 'file_backup',
            'metadata' => ['path' => '/tmp/backup'],
        ]);

        $this->assertSame('file_backup', $rollback->strategy);
        $this->assertSame(['path' => '/tmp/backup'], $rollback->metadata);
    }

    public function test_rollback_data_from_array_without_metadata(): void
    {
        $rollback = RollbackData::fromArray([
            'strategy' => 'git_stash',
        ]);

        $this->assertSame('git_stash', $rollback->strategy);
        $this->assertSame([], $rollback->metadata);
    }

    public function test_rollback_data_roundtrip(): void
    {
        $original = new RollbackData(
            strategy: 'git_stash',
            metadata: ['branch' => 'main', 'files' => ['a.php', 'b.php']],
        );

        $restored = RollbackData::fromArray($original->toArray());

        $this->assertSame($original->strategy, $restored->strategy);
        $this->assertSame($original->metadata, $restored->metadata);
    }

    // ── VerificationResult ──────────────────────────────────────────

    public function test_verification_result_passed(): void
    {
        $result = new VerificationResult(
            stepId: 'step-1',
            passed: true,
            checks: ['syntax_valid', 'tests_pass'],
            warnings: ['deprecation_notice'],
        );

        $this->assertSame('step-1', $result->stepId);
        $this->assertTrue($result->passed);
        $this->assertSame(['syntax_valid', 'tests_pass'], $result->checks);
        $this->assertSame(['deprecation_notice'], $result->warnings);
        $this->assertNull($result->error);
    }

    public function test_verification_result_failed_with_error(): void
    {
        $result = new VerificationResult(
            stepId: 'step-2',
            passed: false,
            checks: ['syntax_valid'],
            warnings: [],
            error: 'Tests failed with exit code 1',
        );

        $this->assertFalse($result->passed);
        $this->assertSame('Tests failed with exit code 1', $result->error);
    }

    public function test_verification_result_defaults(): void
    {
        $result = new VerificationResult(
            stepId: 'step-3',
            passed: true,
        );

        $this->assertSame([], $result->checks);
        $this->assertSame([], $result->warnings);
        $this->assertNull($result->error);
    }

    public function test_verification_result_to_array(): void
    {
        $result = new VerificationResult(
            stepId: 'step-1',
            passed: true,
            checks: ['syntax_valid'],
            warnings: ['deprecation'],
            error: null,
        );

        $this->assertSame([
            'step_id' => 'step-1',
            'passed' => true,
            'checks' => ['syntax_valid'],
            'warnings' => ['deprecation'],
            'error' => null,
        ], $result->toArray());
    }

    public function test_verification_result_to_array_with_error(): void
    {
        $result = new VerificationResult(
            stepId: 'step-2',
            passed: false,
            error: 'Something broke',
        );

        $array = $result->toArray();
        $this->assertSame('step-2', $array['step_id']);
        $this->assertFalse($array['passed']);
        $this->assertSame('Something broke', $array['error']);
    }

    // ── StepResult ──────────────────────────────────────────────────

    public function test_step_result_successful(): void
    {
        $rollback = new RollbackData(strategy: 'git_stash', metadata: ['commit' => 'abc']);
        $result = new StepResult(
            stepId: 'replace-dispatch-now',
            category: StepCategory::SimpleFix,
            success: true,
            description: 'Replaced dispatchNow with dispatchSync',
            filesModified: ['app/Jobs/ProcessOrder.php'],
            diff: '- dispatchNow()\n+ dispatchSync()',
            rollbackData: $rollback,
        );

        $this->assertSame('replace-dispatch-now', $result->stepId);
        $this->assertSame(StepCategory::SimpleFix, $result->category);
        $this->assertTrue($result->success);
        $this->assertSame('Replaced dispatchNow with dispatchSync', $result->description);
        $this->assertSame(['app/Jobs/ProcessOrder.php'], $result->filesModified);
        $this->assertNotNull($result->diff);
        $this->assertNull($result->error);
        $this->assertSame($rollback, $result->rollbackData);
    }

    public function test_step_result_failed_with_error(): void
    {
        $rollback = new RollbackData(strategy: 'none');
        $result = new StepResult(
            stepId: 'transform-config',
            category: StepCategory::Transformation,
            success: false,
            description: 'Failed to transform config',
            error: 'File not found: config/app.php',
            rollbackData: $rollback,
        );

        $this->assertFalse($result->success);
        $this->assertSame('File not found: config/app.php', $result->error);
        $this->assertSame([], $result->filesModified);
        $this->assertNull($result->diff);
        $this->assertSame($rollback, $result->rollbackData);
    }

    public function test_step_result_manual_category(): void
    {
        $result = new StepResult(
            stepId: 'manual-review',
            category: StepCategory::Manual,
            success: true,
            description: 'Manual review completed',
            rollbackData: new RollbackData(strategy: 'none'),
        );

        $this->assertSame(StepCategory::Manual, $result->category);
    }

    public function test_step_result_to_array(): void
    {
        $rollback = new RollbackData(strategy: 'file_backup', metadata: ['path' => '/tmp']);
        $result = new StepResult(
            stepId: 'step-1',
            category: StepCategory::SimpleFix,
            success: true,
            description: 'Applied fix',
            filesModified: ['app/Models/User.php'],
            diff: '--- a\n+++ b',
            error: null,
            rollbackData: $rollback,
        );

        $array = $result->toArray();

        $this->assertSame('step-1', $array['step_id']);
        $this->assertSame('simple_fix', $array['category']);
        $this->assertTrue($array['success']);
        $this->assertSame('Applied fix', $array['description']);
        $this->assertSame(['app/Models/User.php'], $array['files_modified']);
        $this->assertSame('--- a\n+++ b', $array['diff']);
        $this->assertNull($array['error']);
        $this->assertSame([
            'strategy' => 'file_backup',
            'metadata' => ['path' => '/tmp'],
        ], $array['rollback_data']);
    }

    public function test_step_result_to_array_with_empty_rollback(): void
    {
        $result = new StepResult(
            stepId: 'step-2',
            category: StepCategory::Manual,
            success: true,
            description: 'Done',
            rollbackData: new RollbackData(strategy: 'none'),
        );

        $array = $result->toArray();
        $this->assertSame('none', $array['rollback_data']['strategy']);
    }

    // ── SessionProgress ─────────────────────────────────────────────

    public function test_session_progress_construction(): void
    {
        $progress = new SessionProgress(
            completed: 5,
            skipped: 2,
            failed: 1,
            pending: 2,
            total: 10,
        );

        $this->assertSame(5, $progress->completed);
        $this->assertSame(2, $progress->skipped);
        $this->assertSame(1, $progress->failed);
        $this->assertSame(2, $progress->pending);
        $this->assertSame(10, $progress->total);
    }

    public function test_session_progress_percent(): void
    {
        $progress = new SessionProgress(
            completed: 5,
            skipped: 2,
            failed: 1,
            pending: 2,
            total: 10,
        );

        // (5 + 2 + 1) / 10 * 100 = 80.0
        $this->assertSame(80.0, $progress->percent());
    }

    public function test_session_progress_percent_zero_total(): void
    {
        $progress = new SessionProgress(
            completed: 0,
            skipped: 0,
            failed: 0,
            pending: 0,
            total: 0,
        );

        $this->assertSame(0.0, $progress->percent());
    }

    public function test_session_progress_percent_rounding(): void
    {
        $progress = new SessionProgress(
            completed: 1,
            skipped: 0,
            failed: 0,
            pending: 2,
            total: 3,
        );

        // 1/3 * 100 = 33.33
        $this->assertSame(33.33, $progress->percent());
    }

    public function test_session_progress_percent_full(): void
    {
        $progress = new SessionProgress(
            completed: 10,
            skipped: 0,
            failed: 0,
            pending: 0,
            total: 10,
        );

        $this->assertSame(100.0, $progress->percent());
    }

    public function test_session_progress_is_complete_true(): void
    {
        $progress = new SessionProgress(
            completed: 8,
            skipped: 1,
            failed: 1,
            pending: 0,
            total: 10,
        );

        $this->assertTrue($progress->isComplete());
    }

    public function test_session_progress_is_complete_false_with_pending(): void
    {
        $progress = new SessionProgress(
            completed: 5,
            skipped: 0,
            failed: 0,
            pending: 5,
            total: 10,
        );

        $this->assertFalse($progress->isComplete());
    }

    public function test_session_progress_is_complete_false_when_empty(): void
    {
        $progress = new SessionProgress(
            completed: 0,
            skipped: 0,
            failed: 0,
            pending: 0,
            total: 0,
        );

        $this->assertFalse($progress->isComplete());
    }

    public function test_session_progress_to_array(): void
    {
        $progress = new SessionProgress(
            completed: 5,
            skipped: 2,
            failed: 1,
            pending: 2,
            total: 10,
        );

        $this->assertSame([
            'completed' => 5,
            'skipped' => 2,
            'failed' => 1,
            'pending' => 2,
            'total' => 10,
            'percent' => 80.0,
            'is_complete' => false,
        ], $progress->toArray());
    }

    public function test_session_progress_to_array_complete(): void
    {
        $progress = new SessionProgress(
            completed: 3,
            skipped: 2,
            failed: 0,
            pending: 0,
            total: 5,
        );

        $array = $progress->toArray();
        $this->assertSame(100.0, $array['percent']);
        $this->assertTrue($array['is_complete']);
    }
}
