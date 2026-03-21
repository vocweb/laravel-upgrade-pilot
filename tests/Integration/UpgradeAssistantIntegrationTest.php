<?php

declare(strict_types=1);

namespace vocweb\UpgradePilot\Tests\Integration;

use Illuminate\Support\Collection;
use PHPUnit\Framework\TestCase;
use vocweb\UpgradePilot\Analysis\AnalysisResult;
use vocweb\UpgradePilot\Assistant\DTOs\SessionStatus;
use vocweb\UpgradePilot\Assistant\DTOs\StepCategory;
use vocweb\UpgradePilot\Assistant\PlanBuilder;
use vocweb\UpgradePilot\Assistant\SessionManager;
use vocweb\UpgradePilot\Assistant\TransformerRegistry;
use vocweb\UpgradePilot\Assistant\TransformerSandbox;
use vocweb\UpgradePilot\Assistant\Transformers\KernelToBootstrapTransformer;
use vocweb\UpgradePilot\Assistant\UpgradeAssistant;

class UpgradeAssistantIntegrationTest extends TestCase
{
    private string $tempDir;

    private string $fixtureDir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fixtureDir = dirname(__DIR__) . '/Fixtures/laravel10-project';
        $this->tempDir = sys_get_temp_dir() . '/upgrade-pilot-integration-' . uniqid();

        $this->copyDirectory($this->fixtureDir, $this->tempDir);

        // Create a PHP file for code_replace tests
        if (! is_dir($this->tempDir . '/app/Models')) {
            mkdir($this->tempDir . '/app/Models', 0755, true);
        }
        file_put_contents($this->tempDir . '/app/Models/User.php', <<<'PHP'
<?php

namespace App\Models;

class User
{
    public function process()
    {
        ProcessOrder::dispatchNow($this);
    }
}
PHP);
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->tempDir);
        parent::tearDown();
    }

    public function test_plan_builder_creates_plan_from_analysis(): void
    {
        $registry = new TransformerRegistry();
        $registry->register(new KernelToBootstrapTransformer());

        $analysisResult = $this->createAnalysisResult(collect([
            [
                'id' => 'kernel-to-bootstrap',
                'title' => 'Migrate HTTP Kernel to bootstrap/app.php',
                'description' => 'Laravel 11 replaces the HTTP Kernel with bootstrap/app.php.',
                'severity' => 'high',
                'transformer' => 'kernel-to-bootstrap',
            ],
            [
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
                    ['file' => 'app/Models/User.php', 'matches' => [['line' => 9, 'pattern' => 'dispatchNow(', 'match' => 'dispatchNow(']]],
                ],
                'match_count' => 1,
            ],
            [
                'id' => 'carbon-upgrade',
                'title' => 'Update Carbon to v3',
                'description' => 'Carbon 2.x must be updated to 3.x.',
                'severity' => 'high',
                'auto_fix' => [
                    'type' => 'composer_update',
                    'package' => 'nesbot/carbon',
                    'constraint' => '^3.0',
                ],
            ],
            [
                'id' => 'custom-casts-update',
                'title' => 'Update custom Eloquent casts',
                'description' => 'Eloquent casts interface changed.',
                'severity' => 'medium',
                'manual_steps' => [
                    'Review custom cast classes',
                    'Update method signatures',
                ],
            ],
            [
                'id' => 'spatial-types-advisory',
                'title' => 'Review spatial column types',
                'description' => 'Spatial column types changed.',
                'severity' => 'low',
                'detection' => ['type' => 'advisory'],
            ],
        ]));

        $planBuilder = new PlanBuilder($registry);
        $plan = $planBuilder->build($analysisResult, $this->tempDir);

        $this->assertArrayHasKey('simple_fix', $plan->phases);
        $this->assertArrayHasKey('transformation', $plan->phases);
        $this->assertArrayHasKey('manual', $plan->phases);

        $this->assertCount(1, $plan->phases['transformation']);
        $this->assertSame('kernel-to-bootstrap', $plan->phases['transformation'][0]->id());

        $this->assertCount(2, $plan->phases['simple_fix']);
        $simpleFixIds = array_map(fn ($step) => $step->id(), $plan->phases['simple_fix']);
        $this->assertContains('dispatch-now', $simpleFixIds);
        $this->assertContains('carbon-upgrade', $simpleFixIds);

        $this->assertCount(2, $plan->phases['manual']);

        $this->assertSame(5, $plan->totalSteps);
        $this->assertSame(3, $plan->autoFixableSteps);
    }

    public function test_session_create_and_resume(): void
    {
        $sessionManager = new SessionManager('.upgrade-pilot');
        $registry = new TransformerRegistry();
        $planBuilder = new PlanBuilder($registry);

        $analysisResult = $this->createAnalysisResult(collect([
            [
                'id' => 'dispatch-now',
                'title' => 'Replace dispatchNow',
                'description' => 'Use dispatchSync.',
                'severity' => 'medium',
                'auto_fix' => [
                    'type' => 'code_replace',
                    'search' => 'dispatchNow(',
                    'replace' => 'dispatchSync(',
                ],
                'matched_files' => [
                    ['file' => 'app/Models/User.php', 'matches' => [['line' => 9, 'pattern' => 'dispatchNow(', 'match' => 'dispatchNow(']]],
                ],
                'match_count' => 1,
            ],
            [
                'id' => 'manual-review',
                'title' => 'Manual review',
                'description' => 'Manual review required.',
                'severity' => 'low',
                'manual_steps' => ['Review code'],
            ],
        ]));

        $plan = $planBuilder->build($analysisResult, $this->tempDir);
        $session = $sessionManager->create($this->tempDir, $plan);

        $session->markStepCompleted('dispatch-now', ['strategy' => 'none', 'metadata' => []]);
        $session->markStepSkipped('manual-review');
        $sessionManager->save($session);

        $loaded = $sessionManager->load($this->tempDir);

        $this->assertNotNull($loaded);
        $this->assertSame($session->id, $loaded->id);
        $this->assertSame('completed', $loaded->getStepStatus('dispatch-now'));
        $this->assertSame('skipped', $loaded->getStepStatus('manual-review'));

        $progress = $loaded->progress();
        $this->assertSame(1, $progress->completed);
        $this->assertSame(1, $progress->skipped);
        $this->assertSame(0, $progress->pending);
        $this->assertSame(2, $progress->total);
    }

    public function test_execute_code_replace_step_modifies_files(): void
    {
        // Verify file starts with dispatchNow
        $filePath = $this->tempDir . '/app/Models/User.php';
        $this->assertStringContainsString('dispatchNow(', file_get_contents($filePath));

        $assistant = $this->createAssistant();

        $analysisResult = $this->createAnalysisResult(collect([
            [
                'id' => 'dispatch-now',
                'title' => 'Replace dispatchNow',
                'description' => 'Use dispatchSync instead of dispatchNow.',
                'severity' => 'medium',
                'auto_fix' => [
                    'type' => 'code_replace',
                    'search' => 'dispatchNow(',
                    'replace' => 'dispatchSync(',
                ],
                'matched_files' => [
                    ['file' => 'app/Models/User.php', 'matches' => [['line' => 9, 'pattern' => 'dispatchNow(', 'match' => 'dispatchNow(']]],
                ],
                'match_count' => 1,
            ],
        ]));

        $session = $assistant->start($analysisResult, $this->tempDir);
        $result = $assistant->executeNext($session);

        $this->assertNotNull($result);
        $this->assertTrue($result->success);
        $this->assertSame('dispatch-now', $result->stepId);
        $this->assertSame(StepCategory::SimpleFix, $result->category);

        // Verify file was actually modified
        $updatedContent = file_get_contents($filePath);
        $this->assertStringContainsString('dispatchSync(', $updatedContent);
        $this->assertStringNotContainsString('dispatchNow(', $updatedContent);

        // Verify step marked completed in session
        $this->assertSame('completed', $session->getStepStatus('dispatch-now'));
    }

    public function test_skip_step_and_progress(): void
    {
        $assistant = $this->createAssistant();

        // Create a second PHP file for the second step
        file_put_contents($this->tempDir . '/app/Models/User.php', <<<'PHP'
<?php
namespace App\Models;
class User
{
    public function a() { ProcessOrder::dispatchNow($this); }
    public function b() { return HasVersion7Uuids::class; }
}
PHP);

        $analysisResult = $this->createAnalysisResult(collect([
            [
                'id' => 'dispatch-now',
                'title' => 'Replace dispatchNow',
                'description' => 'Use dispatchSync.',
                'severity' => 'medium',
                'auto_fix' => [
                    'type' => 'code_replace',
                    'search' => 'dispatchNow(',
                    'replace' => 'dispatchSync(',
                ],
                'matched_files' => [
                    ['file' => 'app/Models/User.php', 'matches' => [['line' => 5, 'pattern' => 'dispatchNow(', 'match' => 'dispatchNow(']]],
                ],
                'match_count' => 1,
            ],
            [
                'id' => 'uuid-v7',
                'title' => 'Replace HasVersion7Uuids',
                'description' => 'Use HasUuids.',
                'severity' => 'low',
                'auto_fix' => [
                    'type' => 'code_replace',
                    'search' => 'HasVersion7Uuids',
                    'replace' => 'HasUuids',
                ],
                'matched_files' => [
                    ['file' => 'app/Models/User.php', 'matches' => [['line' => 6, 'pattern' => 'HasVersion7Uuids', 'match' => 'HasVersion7Uuids']]],
                ],
                'match_count' => 1,
            ],
        ]));

        $session = $assistant->start($analysisResult, $this->tempDir);

        // Skip the first step
        $assistant->skip($session, 'dispatch-now');

        $progress = $session->progress();
        $this->assertSame(1, $progress->skipped);
        $this->assertSame(1, $progress->pending);
        $this->assertSame(2, $progress->total);
        $this->assertSame('skipped', $session->getStepStatus('dispatch-now'));

        // Execute the second step
        $result = $assistant->executeNext($session);
        $this->assertNotNull($result);
        $this->assertSame('uuid-v7', $result->stepId);
        $this->assertTrue($result->success);

        // Verify: dispatchNow NOT changed (skipped), HasVersion7Uuids IS changed
        $content = file_get_contents($this->tempDir . '/app/Models/User.php');
        $this->assertStringContainsString('dispatchNow(', $content);
        $this->assertStringContainsString('HasUuids', $content);
        $this->assertStringNotContainsString('HasVersion7Uuids', $content);
    }

    public function test_full_workflow_with_pause_resume(): void
    {
        $sessionManager = new SessionManager('.upgrade-pilot');
        $registry = new TransformerRegistry();
        $planBuilder = new PlanBuilder($registry);
        $sandbox = new TransformerSandbox();

        $assistant = new UpgradeAssistant($sessionManager, $planBuilder, $sandbox);

        $analysisResult = $this->createAnalysisResult(collect([
            [
                'id' => 'dispatch-now',
                'title' => 'Replace dispatchNow',
                'description' => 'Use dispatchSync.',
                'severity' => 'medium',
                'auto_fix' => [
                    'type' => 'code_replace',
                    'search' => 'dispatchNow(',
                    'replace' => 'dispatchSync(',
                ],
                'matched_files' => [
                    ['file' => 'app/Models/User.php', 'matches' => [['line' => 9, 'pattern' => 'dispatchNow(', 'match' => 'dispatchNow(']]],
                ],
                'match_count' => 1,
            ],
            [
                'id' => 'manual-review',
                'title' => 'Manual review',
                'description' => 'Manual review required.',
                'severity' => 'low',
                'manual_steps' => ['Review custom casts'],
            ],
        ]));

        // Start session and execute 1 step
        $session = $assistant->start($analysisResult, $this->tempDir);
        $this->assertSame(SessionStatus::InProgress, $session->status);

        $result1 = $assistant->executeNext($session);
        $this->assertNotNull($result1);
        $this->assertTrue($result1->success);
        $this->assertSame('dispatch-now', $result1->stepId);

        $progress = $session->progress();
        $this->assertSame(1, $progress->completed);
        $this->assertSame(1, $progress->pending);

        // Verify session file exists on disk
        $this->assertTrue($sessionManager->exists($this->tempDir));

        // Resume from disk using a fresh UpgradeAssistant
        $newAssistant = new UpgradeAssistant(
            new SessionManager('.upgrade-pilot'),
            new PlanBuilder(new TransformerRegistry()),
            new TransformerSandbox(),
        );

        $resumed = $newAssistant->resume($this->tempDir);
        $this->assertNotNull($resumed);
        $this->assertSame(SessionStatus::InProgress, $resumed->status);

        $resumedProgress = $resumed->progress();
        $this->assertSame(1, $resumedProgress->completed);
        $this->assertSame(1, $resumedProgress->pending);
        $this->assertSame(2, $resumedProgress->total);
        $this->assertSame('completed', $resumed->getStepStatus('dispatch-now'));
        $this->assertSame('pending', $resumed->getStepStatus('manual-review'));
    }

    private function createAssistant(): UpgradeAssistant
    {
        $sessionManager = new SessionManager('.upgrade-pilot');
        $registry = new TransformerRegistry();
        $registry->register(new KernelToBootstrapTransformer());
        $planBuilder = new PlanBuilder($registry);
        $sandbox = new TransformerSandbox();

        return new UpgradeAssistant($sessionManager, $planBuilder, $sandbox);
    }

    private function createAnalysisResult(Collection $breakingChanges): AnalysisResult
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
            breakingChanges: $breakingChanges,
            packageIssues: collect([]),
            deprecations: collect([]),
            configDiffs: collect([]),
            stats: [],
            autoFixablePercent: 50.0,
            estimatedEffort: '1-2 hours',
            missingExtensions: [],
        );
    }

    private function copyDirectory(string $source, string $destination): void
    {
        mkdir($destination, 0755, true);

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($source, \RecursiveDirectoryIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST,
        );

        foreach ($iterator as $item) {
            $target = $destination . '/' . $iterator->getSubPathname();

            if ($item->isDir()) {
                mkdir($target, 0755, true);
            } else {
                copy($item->getPathname(), $target);
            }
        }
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
