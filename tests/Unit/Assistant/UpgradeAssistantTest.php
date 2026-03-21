<?php

declare(strict_types=1);

namespace vocweb\UpgradePilot\Tests\Unit\Assistant;

use PHPUnit\Framework\TestCase;
use vocweb\UpgradePilot\Analysis\AnalysisResult;
use vocweb\UpgradePilot\Assistant\DTOs\SessionStatus;
use vocweb\UpgradePilot\Assistant\PlanBuilder;
use vocweb\UpgradePilot\Assistant\SessionManager;
use vocweb\UpgradePilot\Assistant\TransformerRegistry;
use vocweb\UpgradePilot\Assistant\TransformerSandbox;
use vocweb\UpgradePilot\Assistant\UpgradeAssistant;

class UpgradeAssistantTest extends TestCase
{
    private string $tempDir;

    private UpgradeAssistant $assistant;

    private SessionManager $sessionManager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tempDir = sys_get_temp_dir() . '/upgrade-assistant-test-' . bin2hex(random_bytes(8));
        mkdir($this->tempDir, 0755, true);

        // Create a PHP file with a known pattern for code_replace tests
        mkdir($this->tempDir . '/app/Jobs', 0755, true);
        file_put_contents(
            $this->tempDir . '/app/Jobs/ProcessOrder.php',
            "<?php\n\nnamespace App\\Jobs;\n\nclass ProcessOrder\n{\n    public function handle()\n    {\n        ProcessOrder::dispatchNow(\$this);\n    }\n}\n",
        );

        $this->sessionManager = new SessionManager();
        $registry = new TransformerRegistry();
        $planBuilder = new PlanBuilder($registry);
        $sandbox = new TransformerSandbox();

        $this->assistant = new UpgradeAssistant(
            sessionManager: $this->sessionManager,
            planBuilder: $planBuilder,
            transformerSandbox: $sandbox,
        );
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->tempDir);
        parent::tearDown();
    }

    public function test_start_creates_session_and_plan(): void
    {
        $analysis = $this->makeAnalysisResult([
            [
                'id' => 'dispatch-now',
                'title' => 'Replace dispatchNow',
                'description' => 'Use dispatchSync instead of dispatchNow',
                'severity' => 'high',
                'auto_fix' => [
                    'type' => 'code_replace',
                    'search' => 'dispatchNow(',
                    'replace' => 'dispatchSync(',
                ],
                'matched_files' => [
                    ['file' => 'app/Jobs/ProcessOrder.php', 'matches' => [['line' => 9, 'pattern' => 'dispatchNow(', 'match' => 'dispatchNow(']]],
                ],
                'match_count' => 1,
            ],
        ]);

        $session = $this->assistant->start($analysis, $this->tempDir);

        $this->assertNotEmpty($session->id);
        $this->assertSame($this->tempDir, $session->basePath);
        $this->assertSame(SessionStatus::InProgress, $session->status);
        $this->assertSame(1, $session->plan->totalSteps);
        $this->assertCount(1, $session->plan->phases['simple_fix']);
        $this->assertSame('dispatch-now', $session->plan->phases['simple_fix'][0]->id());

        // Session should be persisted
        $this->assertTrue($this->sessionManager->exists($this->tempDir));
    }

    public function test_execute_next_runs_first_pending_step(): void
    {
        $analysis = $this->makeAnalysisResult([
            [
                'id' => 'dispatch-now',
                'title' => 'Replace dispatchNow',
                'description' => 'Use dispatchSync instead of dispatchNow',
                'severity' => 'high',
                'auto_fix' => [
                    'type' => 'code_replace',
                    'search' => 'dispatchNow(',
                    'replace' => 'dispatchSync(',
                ],
                'matched_files' => [
                    ['file' => 'app/Jobs/ProcessOrder.php', 'matches' => [['line' => 9, 'pattern' => 'dispatchNow(', 'match' => 'dispatchNow(']]],
                ],
                'match_count' => 1,
            ],
        ]);

        $session = $this->assistant->start($analysis, $this->tempDir);
        $result = $this->assistant->executeNext($session);

        $this->assertNotNull($result);
        $this->assertTrue($result->success);
        $this->assertSame('dispatch-now', $result->stepId);

        // Step should be marked completed
        $this->assertSame('completed', $session->getStepStatus('dispatch-now'));

        // PHP file should be updated with dispatchSync
        $content = file_get_contents($this->tempDir . '/app/Jobs/ProcessOrder.php');
        $this->assertStringContainsString('dispatchSync(', $content);
        $this->assertStringNotContainsString('dispatchNow(', $content);
    }

    public function test_execute_next_returns_null_when_all_complete(): void
    {
        $analysis = $this->makeAnalysisResult([
            [
                'id' => 'dispatch-now',
                'title' => 'Replace dispatchNow',
                'description' => 'Use dispatchSync instead of dispatchNow',
                'severity' => 'high',
                'auto_fix' => [
                    'type' => 'code_replace',
                    'search' => 'dispatchNow(',
                    'replace' => 'dispatchSync(',
                ],
                'matched_files' => [
                    ['file' => 'app/Jobs/ProcessOrder.php', 'matches' => [['line' => 9, 'pattern' => 'dispatchNow(', 'match' => 'dispatchNow(']]],
                ],
                'match_count' => 1,
            ],
        ]);

        $session = $this->assistant->start($analysis, $this->tempDir);

        // Execute the only step
        $this->assistant->executeNext($session);

        // Now there are no more pending steps
        $result = $this->assistant->executeNext($session);
        $this->assertNull($result);

        // Session should be marked complete
        $this->assertSame(SessionStatus::Completed, $session->status);
    }

    public function test_skip_marks_step_skipped(): void
    {
        $analysis = $this->makeAnalysisResult([
            [
                'id' => 'dispatch-now',
                'title' => 'Replace dispatchNow',
                'description' => 'Use dispatchSync instead of dispatchNow',
                'severity' => 'high',
                'auto_fix' => [
                    'type' => 'code_replace',
                    'search' => 'dispatchNow(',
                    'replace' => 'dispatchSync(',
                ],
                'matched_files' => [
                    ['file' => 'app/Jobs/ProcessOrder.php', 'matches' => [['line' => 9, 'pattern' => 'dispatchNow(', 'match' => 'dispatchNow(']]],
                ],
                'match_count' => 1,
            ],
        ]);

        $session = $this->assistant->start($analysis, $this->tempDir);
        $this->assistant->skip($session, 'dispatch-now');

        $this->assertSame('skipped', $session->getStepStatus('dispatch-now'));

        // Session should be saved (reload and verify)
        $loaded = $this->sessionManager->load($this->tempDir);
        $this->assertNotNull($loaded);
        $this->assertSame('skipped', $loaded->getStepStatus('dispatch-now'));
    }

    public function test_session_saved_after_each_operation(): void
    {
        $analysis = $this->makeAnalysisResult([
            [
                'id' => 'dispatch-now',
                'title' => 'Replace dispatchNow',
                'description' => 'Use dispatchSync instead of dispatchNow',
                'severity' => 'high',
                'auto_fix' => [
                    'type' => 'code_replace',
                    'search' => 'dispatchNow(',
                    'replace' => 'dispatchSync(',
                ],
                'matched_files' => [
                    ['file' => 'app/Jobs/ProcessOrder.php', 'matches' => [['line' => 9, 'pattern' => 'dispatchNow(', 'match' => 'dispatchNow(']]],
                ],
                'match_count' => 1,
            ],
            [
                'id' => 'manual-check',
                'title' => 'Manual check needed',
                'description' => 'Check something manually',
                'severity' => 'low',
                'manual_steps' => ['Review the config files'],
            ],
        ]);

        $session = $this->assistant->start($analysis, $this->tempDir);

        // After start, session should be saved
        $loaded = $this->sessionManager->load($this->tempDir);
        $this->assertNotNull($loaded);
        $this->assertSame($session->id, $loaded->id);

        // Execute first step
        $this->assistant->executeNext($session);

        // Reload and verify step status persisted
        $loaded = $this->sessionManager->load($this->tempDir);
        $this->assertSame('completed', $loaded->getStepStatus('dispatch-now'));
        $this->assertSame('pending', $loaded->getStepStatus('manual-check'));

        // Skip second step
        $this->assistant->skip($session, 'manual-check');

        // Reload and verify skip persisted
        $loaded = $this->sessionManager->load($this->tempDir);
        $this->assertSame('skipped', $loaded->getStepStatus('manual-check'));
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
