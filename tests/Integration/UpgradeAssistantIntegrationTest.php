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
            // 1. Breaking change with `transformer` key -> should go to transformation phase
            [
                'id' => 'kernel-to-bootstrap',
                'title' => 'Migrate HTTP Kernel to bootstrap/app.php',
                'description' => 'Laravel 11 replaces the HTTP Kernel with bootstrap/app.php.',
                'severity' => 'high',
                'transformer' => 'kernel-to-bootstrap',
            ],
            // 2. Breaking change with `auto_fix` key -> should go to simple_fix phase
            [
                'id' => 'carbon-upgrade',
                'title' => 'Update Carbon to v3',
                'description' => 'Carbon 2.x must be updated to 3.x.',
                'severity' => 'medium',
                'auto_fix' => [
                    'type' => 'composer_update',
                    'package' => 'nesbot/carbon',
                    'constraint' => '^3.0',
                ],
            ],
            // 3. Another auto_fix change -> should go to simple_fix phase
            [
                'id' => 'guzzle-upgrade',
                'title' => 'Update Guzzle constraint',
                'description' => 'Guzzle constraint update.',
                'severity' => 'low',
                'auto_fix' => [
                    'type' => 'composer_update',
                    'package' => 'guzzlehttp/guzzle',
                    'constraint' => '^7.8',
                ],
            ],
            // 4. Manual change (has manual_steps) -> should go to manual phase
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
            // 5. Another manual change (detection type advisory) -> should go to manual phase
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

        // Assert 3 phases exist
        $this->assertArrayHasKey('simple_fix', $plan->phases);
        $this->assertArrayHasKey('transformation', $plan->phases);
        $this->assertArrayHasKey('manual', $plan->phases);

        // Assert transformer-backed changes are in transformation phase
        $this->assertCount(1, $plan->phases['transformation']);
        $this->assertSame('kernel-to-bootstrap', $plan->phases['transformation'][0]->id());
        $this->assertSame(StepCategory::Transformation, $plan->phases['transformation'][0]->category());

        // Assert auto_fix changes are in simple_fix phase
        $this->assertCount(2, $plan->phases['simple_fix']);
        $simpleFixIds = array_map(fn ($step) => $step->id(), $plan->phases['simple_fix']);
        $this->assertContains('carbon-upgrade', $simpleFixIds);
        $this->assertContains('guzzle-upgrade', $simpleFixIds);

        // Assert manual changes are in manual phase
        $this->assertCount(2, $plan->phases['manual']);
        $manualIds = array_map(fn ($step) => $step->id(), $plan->phases['manual']);
        $this->assertContains('custom-casts-update', $manualIds);
        $this->assertContains('spatial-types-advisory', $manualIds);

        // Assert totals
        $this->assertSame(5, $plan->totalSteps);
        $this->assertSame(3, $plan->autoFixableSteps); // 2 simple_fix + 1 transformation
    }

    public function test_session_create_and_resume(): void
    {
        $sessionManager = new SessionManager('.upgrade-pilot');

        $registry = new TransformerRegistry();
        $registry->register(new KernelToBootstrapTransformer());

        $planBuilder = new PlanBuilder($registry);

        $analysisResult = $this->createAnalysisResult(collect([
            [
                'id' => 'kernel-to-bootstrap',
                'title' => 'Migrate HTTP Kernel',
                'description' => 'Migrate kernel.',
                'severity' => 'high',
                'transformer' => 'kernel-to-bootstrap',
            ],
            [
                'id' => 'carbon-upgrade',
                'title' => 'Update Carbon',
                'description' => 'Update Carbon.',
                'severity' => 'medium',
                'auto_fix' => [
                    'type' => 'composer_update',
                    'package' => 'nesbot/carbon',
                    'constraint' => '^3.0',
                ],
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

        // Mark some steps completed/skipped
        $session->markStepCompleted('carbon-upgrade', ['strategy' => 'none', 'metadata' => []]);
        $session->markStepSkipped('manual-review');
        $sessionManager->save($session);

        // Load session from disk
        $loaded = $sessionManager->load($this->tempDir);

        $this->assertNotNull($loaded);
        $this->assertSame($session->id, $loaded->id);
        $this->assertSame('completed', $loaded->getStepStatus('carbon-upgrade'));
        $this->assertSame('skipped', $loaded->getStepStatus('manual-review'));
        $this->assertSame('pending', $loaded->getStepStatus('kernel-to-bootstrap'));

        // Verify progress
        $progress = $loaded->progress();
        $this->assertSame(1, $progress->completed);
        $this->assertSame(1, $progress->skipped);
        $this->assertSame(1, $progress->pending);
        $this->assertSame(3, $progress->total);
    }

    public function test_execute_simple_fix_step_modifies_files(): void
    {
        // Verify composer.json starts with the old constraint
        $composerPath = $this->tempDir . '/composer.json';
        $originalComposer = json_decode(file_get_contents($composerPath), true);
        $this->assertSame('^2.0', $originalComposer['require']['nesbot/carbon']);

        $assistant = $this->createAssistant();

        $analysisResult = $this->createAnalysisResult(collect([
            [
                'id' => 'carbon-upgrade',
                'title' => 'Update Carbon to v3',
                'description' => 'Carbon 2.x must be updated to 3.x.',
                'severity' => 'medium',
                'auto_fix' => [
                    'type' => 'composer_update',
                    'package' => 'nesbot/carbon',
                    'constraint' => '^3.0',
                ],
            ],
        ]));

        $session = $assistant->start($analysisResult, $this->tempDir);
        $result = $assistant->executeNext($session);

        // Verify the step result
        $this->assertNotNull($result);
        $this->assertTrue($result->success);
        $this->assertSame('carbon-upgrade', $result->stepId);
        $this->assertSame(StepCategory::SimpleFix, $result->category);

        // Verify composer.json was modified
        $updatedComposer = json_decode(file_get_contents($composerPath), true);
        $this->assertSame('^3.0', $updatedComposer['require']['nesbot/carbon']);

        // Verify step marked completed in session
        $this->assertSame('completed', $session->getStepStatus('carbon-upgrade'));
    }

    public function test_skip_step_and_progress(): void
    {
        $assistant = $this->createAssistant();

        $analysisResult = $this->createAnalysisResult(collect([
            [
                'id' => 'carbon-upgrade',
                'title' => 'Update Carbon to v3',
                'description' => 'Update Carbon.',
                'severity' => 'medium',
                'auto_fix' => [
                    'type' => 'composer_update',
                    'package' => 'nesbot/carbon',
                    'constraint' => '^3.0',
                ],
            ],
            [
                'id' => 'guzzle-upgrade',
                'title' => 'Update Guzzle',
                'description' => 'Update Guzzle.',
                'severity' => 'low',
                'auto_fix' => [
                    'type' => 'composer_update',
                    'package' => 'guzzlehttp/guzzle',
                    'constraint' => '^7.8',
                ],
            ],
        ]));

        $session = $assistant->start($analysisResult, $this->tempDir);

        // Skip the first step
        $assistant->skip($session, 'carbon-upgrade');

        // Verify progress reflects the skip
        $progress = $session->progress();
        $this->assertSame(1, $progress->skipped);
        $this->assertSame(1, $progress->pending);
        $this->assertSame(2, $progress->total);
        $this->assertSame('skipped', $session->getStepStatus('carbon-upgrade'));

        // Verify next executeNext runs the second step
        $result = $assistant->executeNext($session);
        $this->assertNotNull($result);
        $this->assertSame('guzzle-upgrade', $result->stepId);
        $this->assertTrue($result->success);

        // Verify composer.json: carbon NOT changed, guzzle IS changed
        $composerPath = $this->tempDir . '/composer.json';
        $updatedComposer = json_decode(file_get_contents($composerPath), true);
        $this->assertSame('^2.0', $updatedComposer['require']['nesbot/carbon']);
        $this->assertSame('^7.8', $updatedComposer['require']['guzzlehttp/guzzle']);
    }

    public function test_full_workflow_with_pause_resume(): void
    {
        $sessionManager = new SessionManager('.upgrade-pilot');
        $registry = new TransformerRegistry();
        $registry->register(new KernelToBootstrapTransformer());
        $planBuilder = new PlanBuilder($registry);
        $sandbox = new TransformerSandbox();

        $assistant = new UpgradeAssistant($sessionManager, $planBuilder, $sandbox);

        $analysisResult = $this->createAnalysisResult(collect([
            [
                'id' => 'carbon-upgrade',
                'title' => 'Update Carbon to v3',
                'description' => 'Update Carbon.',
                'severity' => 'medium',
                'auto_fix' => [
                    'type' => 'composer_update',
                    'package' => 'nesbot/carbon',
                    'constraint' => '^3.0',
                ],
            ],
            [
                'id' => 'guzzle-upgrade',
                'title' => 'Update Guzzle',
                'description' => 'Update Guzzle.',
                'severity' => 'low',
                'auto_fix' => [
                    'type' => 'composer_update',
                    'package' => 'guzzlehttp/guzzle',
                    'constraint' => '^7.8',
                ],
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
        $this->assertSame('carbon-upgrade', $result1->stepId);

        // Verify progress after 1 step
        $progress = $session->progress();
        $this->assertSame(1, $progress->completed);
        $this->assertSame(2, $progress->pending);

        // Simulate pause: session is saved to disk by executeNext already
        // Verify session file exists on disk
        $this->assertTrue($sessionManager->exists($this->tempDir));

        // Resume from disk using a fresh UpgradeAssistant
        $newSessionManager = new SessionManager('.upgrade-pilot');
        $newRegistry = new TransformerRegistry();
        $newRegistry->register(new KernelToBootstrapTransformer());
        $newPlanBuilder = new PlanBuilder($newRegistry);
        $newSandbox = new TransformerSandbox();
        $newAssistant = new UpgradeAssistant($newSessionManager, $newPlanBuilder, $newSandbox);

        $resumed = $newAssistant->resume($this->tempDir);
        $this->assertNotNull($resumed);
        $this->assertSame(SessionStatus::InProgress, $resumed->status);

        // Verify progress continues from where it left off
        $resumedProgress = $resumed->progress();
        $this->assertSame(1, $resumedProgress->completed);
        $this->assertSame(2, $resumedProgress->pending);
        $this->assertSame(3, $resumedProgress->total);
        $this->assertSame('completed', $resumed->getStepStatus('carbon-upgrade'));
        $this->assertSame('pending', $resumed->getStepStatus('guzzle-upgrade'));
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
