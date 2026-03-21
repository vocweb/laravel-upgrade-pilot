<?php

declare(strict_types=1);

namespace vocweb\UpgradePilot\Tests\Integration\Transformers;

use PHPUnit\Framework\TestCase;
use vocweb\UpgradePilot\Assistant\DTOs\RollbackData;
use vocweb\UpgradePilot\Assistant\DTOs\StepCategory;
use vocweb\UpgradePilot\Assistant\Transformers\KernelToBootstrapTransformer;

class KernelToBootstrapTransformerTest extends TestCase
{
    private string $tempDir;

    private string $fixtureDir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fixtureDir = dirname(__DIR__, 2) . '/Fixtures/laravel10-project';
        $this->tempDir = sys_get_temp_dir() . '/upgrade-pilot-kernel-test-' . uniqid();

        $this->copyDirectory($this->fixtureDir, $this->tempDir);

        // Ensure routes directory exists for generated bootstrap/app.php references
        mkdir($this->tempDir . '/routes', 0755, true);
        file_put_contents($this->tempDir . '/routes/web.php', "<?php\n");
        file_put_contents($this->tempDir . '/routes/console.php', "<?php\n");
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->tempDir);
        parent::tearDown();
    }

    public function test_applicable_when_kernel_exists(): void
    {
        $transformer = new KernelToBootstrapTransformer();

        $this->assertTrue($transformer->applicable($this->tempDir));
    }

    public function test_not_applicable_when_no_kernel(): void
    {
        $emptyDir = sys_get_temp_dir() . '/upgrade-pilot-empty-' . uniqid();
        mkdir($emptyDir, 0755, true);

        try {
            $transformer = new KernelToBootstrapTransformer();
            $this->assertFalse($transformer->applicable($emptyDir));
        } finally {
            $this->removeDirectory($emptyDir);
        }
    }

    public function test_execute_generates_bootstrap_app(): void
    {
        $transformer = new KernelToBootstrapTransformer();
        $result = $transformer->execute($this->tempDir);

        $this->assertTrue($result->success);
        $this->assertSame('kernel-to-bootstrap', $result->stepId);
        $this->assertSame(StepCategory::Transformation, $result->category);
        $this->assertFileExists($this->tempDir . '/bootstrap/app.php');

        $content = file_get_contents($this->tempDir . '/bootstrap/app.php');

        // L11-style structure checks
        $this->assertStringContainsString('Application::configure(', $content);
        $this->assertStringContainsString('->withRouting(', $content);
        $this->assertStringContainsString('->withMiddleware(', $content);
        $this->assertStringContainsString('->withExceptions(', $content);
        $this->assertStringContainsString('->create()', $content);
    }

    public function test_execute_removes_kernel(): void
    {
        $transformer = new KernelToBootstrapTransformer();
        $transformer->execute($this->tempDir);

        $this->assertFileDoesNotExist($this->tempDir . '/app/Http/Kernel.php');
    }

    public function test_execute_preserves_custom_middleware(): void
    {
        $transformer = new KernelToBootstrapTransformer();
        $transformer->execute($this->tempDir);

        $content = file_get_contents($this->tempDir . '/bootstrap/app.php');

        // Custom web middleware must be preserved
        $this->assertStringContainsString('CustomWebMiddleware', $content);

        // Custom alias (guest points to App namespace) must be preserved
        $this->assertStringContainsString('RedirectIfAuthenticated', $content);

        // Framework-default middleware should NOT appear
        $this->assertStringNotContainsString('HandleCors', $content);
        $this->assertStringNotContainsString('ValidatePostSize', $content);
        $this->assertStringNotContainsString('TrimStrings', $content);
        $this->assertStringNotContainsString('ConvertEmptyStringsToNull', $content);
        $this->assertStringNotContainsString('EncryptCookies', $content);
        $this->assertStringNotContainsString('StartSession', $content);
        $this->assertStringNotContainsString('VerifyCsrfToken', $content);
    }

    public function test_verify_passes_after_successful_migration(): void
    {
        $transformer = new KernelToBootstrapTransformer();
        $transformer->execute($this->tempDir);

        $verification = $transformer->verify($this->tempDir);

        $this->assertTrue($verification->passed);
        $this->assertSame('kernel-to-bootstrap', $verification->stepId);
        $this->assertNotEmpty($verification->checks);
    }

    public function test_rollback_returns_false(): void
    {
        $transformer = new KernelToBootstrapTransformer();
        $rollbackData = new RollbackData('none');

        $this->assertFalse($transformer->rollback($this->tempDir, $rollbackData));
    }

    public function test_id_returns_correct_identifier(): void
    {
        $transformer = new KernelToBootstrapTransformer();

        $this->assertSame('kernel-to-bootstrap', $transformer->id());
    }

    public function test_description_returns_non_empty_string(): void
    {
        $transformer = new KernelToBootstrapTransformer();

        $this->assertNotEmpty($transformer->description());
    }

    public function test_upgrade_step_returns_correct_version(): void
    {
        $transformer = new KernelToBootstrapTransformer();

        $this->assertSame('10-to-11', $transformer->upgradeStep());
    }

    public function test_execute_returns_diff(): void
    {
        $transformer = new KernelToBootstrapTransformer();
        $result = $transformer->execute($this->tempDir);

        $this->assertNotNull($result->diff);
        $this->assertStringContainsString('bootstrap/app.php', $result->diff);
    }

    public function test_execute_returns_files_modified(): void
    {
        $transformer = new KernelToBootstrapTransformer();
        $result = $transformer->execute($this->tempDir);

        $this->assertContains('bootstrap/app.php', $result->filesModified);
        $this->assertContains('app/Http/Kernel.php', $result->filesModified);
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
