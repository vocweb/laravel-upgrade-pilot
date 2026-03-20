<?php

declare(strict_types=1);

namespace vocweb\UpgradePilot\Tests\Unit\Assistant;

use PHPUnit\Framework\TestCase;
use vocweb\UpgradePilot\Assistant\Contracts\UpgradeStepInterface;
use vocweb\UpgradePilot\Assistant\DTOs\SessionProgress;
use vocweb\UpgradePilot\Assistant\DTOs\SessionStatus;
use vocweb\UpgradePilot\Assistant\DTOs\UpgradePlan;
use vocweb\UpgradePilot\Assistant\DTOs\UpgradeSession;
use vocweb\UpgradePilot\Assistant\SessionManager;

class SessionManagerTest extends TestCase
{
    private string $tempDir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tempDir = sys_get_temp_dir() . '/upgrade-pilot-test-' . bin2hex(random_bytes(8));
        mkdir($this->tempDir, 0755, true);
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->tempDir);

        parent::tearDown();
    }

    // ── test_create_session ─────────────────────────────────────────

    public function test_create_session(): void
    {
        $manager = new SessionManager();
        $plan = $this->createPlan();

        $session = $manager->create($this->tempDir, $plan);

        $this->assertInstanceOf(UpgradeSession::class, $session);
        $this->assertNotEmpty($session->id);
        $this->assertSame($this->tempDir, $session->basePath);
        $this->assertSame($plan, $session->plan);
        $this->assertSame(SessionStatus::Pending, $session->status);

        // Verify file was written to disk
        $this->assertFileExists($this->tempDir . '/.upgrade-pilot/session.json');
    }

    // ── test_save_and_load_round_trip ───────────────────────────────

    public function test_save_and_load_round_trip(): void
    {
        $manager = new SessionManager();
        $plan = $this->createPlan();

        $session = $manager->create($this->tempDir, $plan);
        $originalId = $session->id;

        // Change status
        $session->status = SessionStatus::InProgress;
        $session->markStepCompleted('step-1', ['backup' => '/tmp/backup']);
        $manager->save($session);

        // Load and verify
        $loaded = $manager->load($this->tempDir);

        $this->assertInstanceOf(UpgradeSession::class, $loaded);
        $this->assertSame($originalId, $loaded->id);
        $this->assertSame($this->tempDir, $loaded->basePath);
        $this->assertSame(SessionStatus::InProgress, $loaded->status);
        $this->assertSame('completed', $loaded->getStepStatus('step-1'));
        $this->assertSame(['backup' => '/tmp/backup'], $loaded->getStepRollbackData('step-1'));

        // Verify plan was preserved
        $this->assertSame('10.x', $loaded->plan->fromVersion);
        $this->assertSame('11.x', $loaded->plan->toVersion);
        $this->assertSame(3, $loaded->plan->totalSteps);
    }

    // ── test_exists_and_delete ──────────────────────────────────────

    public function test_exists_and_delete(): void
    {
        $manager = new SessionManager();
        $plan = $this->createPlan();

        $this->assertFalse($manager->exists($this->tempDir));

        $manager->create($this->tempDir, $plan);
        $this->assertTrue($manager->exists($this->tempDir));

        $manager->delete($this->tempDir);
        $this->assertFalse($manager->exists($this->tempDir));
    }

    // ── test_load_returns_null_when_no_session ──────────────────────

    public function test_load_returns_null_when_no_session(): void
    {
        $manager = new SessionManager();

        $this->assertNull($manager->load($this->tempDir));
    }

    // ── test_session_step_tracking ──────────────────────────────────

    public function test_session_step_tracking(): void
    {
        $plan = $this->createPlan();
        $session = new UpgradeSession(
            id: 'test-session-id',
            basePath: $this->tempDir,
            plan: $plan,
        );

        // All steps start as pending
        $this->assertSame('pending', $session->getStepStatus('step-1'));
        $this->assertSame('pending', $session->getStepStatus('step-2'));
        $this->assertSame('pending', $session->getStepStatus('step-3'));

        // Mark step-1 completed with rollback data
        $session->markStepCompleted('step-1', ['file' => 'backup.php']);
        $this->assertSame('completed', $session->getStepStatus('step-1'));
        $this->assertSame(['file' => 'backup.php'], $session->getStepRollbackData('step-1'));

        // Mark step-2 skipped
        $session->markStepSkipped('step-2');
        $this->assertSame('skipped', $session->getStepStatus('step-2'));

        // Mark step-3 failed
        $session->markStepFailed('step-3', 'Something went wrong');
        $this->assertSame('failed', $session->getStepStatus('step-3'));

        // Unknown step is pending
        $this->assertSame('pending', $session->getStepStatus('non-existent'));

        // Rollback data is null for non-completed steps
        $this->assertNull($session->getStepRollbackData('step-2'));
        $this->assertNull($session->getStepRollbackData('non-existent'));
    }

    // ── test_session_progress ───────────────────────────────────────

    public function test_session_progress(): void
    {
        $plan = $this->createPlan();
        $session = new UpgradeSession(
            id: 'test-session-id',
            basePath: $this->tempDir,
            plan: $plan,
        );

        // Initially all pending
        $progress = $session->progress();
        $this->assertInstanceOf(SessionProgress::class, $progress);
        $this->assertSame(0, $progress->completed);
        $this->assertSame(0, $progress->skipped);
        $this->assertSame(0, $progress->failed);
        $this->assertSame(3, $progress->pending);
        $this->assertSame(3, $progress->total);
        $this->assertFalse($session->isComplete());

        // Complete one step
        $session->markStepCompleted('step-1');
        $progress = $session->progress();
        $this->assertSame(1, $progress->completed);
        $this->assertSame(2, $progress->pending);

        // Skip one step
        $session->markStepSkipped('step-2');
        $progress = $session->progress();
        $this->assertSame(1, $progress->completed);
        $this->assertSame(1, $progress->skipped);
        $this->assertSame(1, $progress->pending);
        $this->assertFalse($session->isComplete());

        // Fail last step
        $session->markStepFailed('step-3', 'error');
        $progress = $session->progress();
        $this->assertSame(1, $progress->completed);
        $this->assertSame(1, $progress->skipped);
        $this->assertSame(1, $progress->failed);
        $this->assertSame(0, $progress->pending);
        $this->assertSame(3, $progress->total);
        $this->assertTrue($session->isComplete());
    }

    // ── test_session_to_array_and_from_array ────────────────────────

    public function test_session_to_array_and_from_array(): void
    {
        $plan = $this->createPlan();
        $session = new UpgradeSession(
            id: 'roundtrip-id',
            basePath: $this->tempDir,
            plan: $plan,
            status: SessionStatus::InProgress,
        );

        $session->markStepCompleted('step-1', ['rollback' => 'data']);
        $session->markStepSkipped('step-2');

        $array = $session->toArray();

        $this->assertSame('roundtrip-id', $array['id']);
        $this->assertSame($this->tempDir, $array['base_path']);
        $this->assertSame('in_progress', $array['status']);
        $this->assertArrayHasKey('plan', $array);
        $this->assertArrayHasKey('steps', $array);
        $this->assertArrayHasKey('history', $array);

        // Restore from array
        $restored = UpgradeSession::fromArray($array);

        $this->assertSame('roundtrip-id', $restored->id);
        $this->assertSame($this->tempDir, $restored->basePath);
        $this->assertSame(SessionStatus::InProgress, $restored->status);
        $this->assertSame('completed', $restored->getStepStatus('step-1'));
        $this->assertSame('skipped', $restored->getStepStatus('step-2'));
        $this->assertSame('pending', $restored->getStepStatus('step-3'));
        $this->assertSame(['rollback' => 'data'], $restored->getStepRollbackData('step-1'));
    }

    // ── test_custom_session_dir ─────────────────────────────────────

    public function test_custom_session_dir(): void
    {
        $manager = new SessionManager('.custom-upgrade-dir');
        $plan = $this->createPlan();

        $session = $manager->create($this->tempDir, $plan);

        $this->assertFileExists($this->tempDir . '/.custom-upgrade-dir/session.json');
        $this->assertTrue($manager->exists($this->tempDir));
    }

    // ── Helpers ─────────────────────────────────────────────────────

    private function createPlan(): UpgradePlan
    {
        $step1 = $this->createMockStep('step-1', 'Fix deprecated methods');
        $step2 = $this->createMockStep('step-2', 'Update config files');
        $step3 = $this->createMockStep('step-3', 'Manual review');

        return new UpgradePlan(
            fromVersion: '10.x',
            toVersion: '11.x',
            phases: [
                'automated' => [$step1, $step2],
                'manual' => [$step3],
            ],
            totalSteps: 3,
            autoFixableSteps: 2,
            estimatedTotalEffort: '15 minutes',
        );
    }

    private function createMockStep(string $id, string $title): UpgradeStepInterface
    {
        $step = $this->createMock(UpgradeStepInterface::class);
        $step->method('id')->willReturn($id);
        $step->method('title')->willReturn($title);
        $step->method('toArray')->willReturn([
            'id' => $id,
            'title' => $title,
            'severity' => 'medium',
            'category' => 'simple_fix',
            'estimated_effort' => '< 1 min',
        ]);

        return $step;
    }

    private function removeDirectory(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }

        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \RecursiveDirectoryIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );

        foreach ($items as $item) {
            if ($item->isDir()) {
                rmdir($item->getPathname());
            } else {
                unlink($item->getPathname());
            }
        }

        rmdir($dir);
    }
}
