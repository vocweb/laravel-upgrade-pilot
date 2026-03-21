<?php

declare(strict_types=1);

namespace vocweb\UpgradePilot\Tests\Integration\Transformers;

use PHPUnit\Framework\TestCase;
use vocweb\UpgradePilot\Assistant\DTOs\RollbackData;
use vocweb\UpgradePilot\Assistant\Transformers\SlimSkeletonTransformer;

class SlimSkeletonTransformerTest extends TestCase
{
    private string $tempDir;

    private string $fixtureDir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fixtureDir = dirname(__DIR__, 2) . '/Fixtures/laravel10-project';
        $this->tempDir = sys_get_temp_dir() . '/upgrade-pilot-slim-test-' . uniqid();

        $this->copyDirectory($this->fixtureDir, $this->tempDir);
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->tempDir);
        parent::tearDown();
    }

    public function test_applicable_always_true(): void
    {
        $transformer = new SlimSkeletonTransformer();

        $this->assertTrue($transformer->applicable($this->tempDir));

        // Also true for empty directory
        $emptyDir = sys_get_temp_dir() . '/upgrade-pilot-empty-slim-' . uniqid();
        mkdir($emptyDir, 0755, true);

        try {
            $this->assertTrue($transformer->applicable($emptyDir));
        } finally {
            $this->removeDirectory($emptyDir);
        }
    }

    public function test_execute_removes_stock_middleware(): void
    {
        $transformer = new SlimSkeletonTransformer();
        $result = $transformer->execute($this->tempDir);

        $this->assertTrue($result->success);
        $this->assertSame('slim-skeleton-cleanup', $result->stepId);

        // Stock middleware should be removed
        $this->assertFileDoesNotExist($this->tempDir . '/app/Http/Middleware/Authenticate.php');
        $this->assertFileDoesNotExist($this->tempDir . '/app/Http/Middleware/EncryptCookies.php');
        $this->assertFileDoesNotExist($this->tempDir . '/app/Http/Middleware/PreventRequestsDuringMaintenance.php');
        $this->assertFileDoesNotExist($this->tempDir . '/app/Http/Middleware/TrimStrings.php');
        $this->assertFileDoesNotExist($this->tempDir . '/app/Http/Middleware/ValidateSignature.php');
        $this->assertFileDoesNotExist($this->tempDir . '/app/Http/Middleware/VerifyCsrfToken.php');
        $this->assertFileDoesNotExist($this->tempDir . '/app/Http/Middleware/RedirectIfAuthenticated.php');
    }

    public function test_execute_preserves_custom_middleware(): void
    {
        // CustomWebMiddleware does NOT extend a framework middleware class
        // and should be preserved
        $this->assertFileExists($this->tempDir . '/app/Http/Middleware/CustomWebMiddleware.php');

        $transformer = new SlimSkeletonTransformer();
        $transformer->execute($this->tempDir);

        // Custom middleware must remain
        $this->assertFileExists($this->tempDir . '/app/Http/Middleware/CustomWebMiddleware.php');
    }

    public function test_execute_preserves_heavily_customized_stock_middleware(): void
    {
        // Write a heavily customized EncryptCookies
        $customContent = <<<'PHP'
<?php

namespace App\Http\Middleware;

use Illuminate\Cookie\Middleware\EncryptCookies as Middleware;

class EncryptCookies extends Middleware
{
    protected $except = [
        'tracking_cookie',
        'analytics_session',
    ];

    public function encrypt($response)
    {
        // Extensive custom encryption logic
        $this->performCustomValidation($response);
        $this->logEncryptionMetrics($response);
        $this->applyCustomHeaders($response);
        $this->transformPayload($response);
        $this->validateIntegrity($response);
        $this->auditTrail($response);
        $this->notifyMonitoring($response);
        $this->cacheResult($response);
        return parent::encrypt($response);
    }

    private function performCustomValidation($response)
    {
        // Custom validation logic
        if (!$response->hasHeader('X-Custom')) {
            throw new \RuntimeException('Missing required header');
        }
    }

    private function logEncryptionMetrics($response)
    {
        // Logging
    }

    private function applyCustomHeaders($response)
    {
        // Custom headers
    }

    private function transformPayload($response)
    {
        // Payload transform
    }

    private function validateIntegrity($response)
    {
        // Integrity check
    }

    private function auditTrail($response)
    {
        // Audit
    }

    private function notifyMonitoring($response)
    {
        // Monitoring
    }

    private function cacheResult($response)
    {
        // Cache
    }
}
PHP;
        file_put_contents($this->tempDir . '/app/Http/Middleware/EncryptCookies.php', $customContent);

        $transformer = new SlimSkeletonTransformer();
        $result = $transformer->execute($this->tempDir);

        $this->assertTrue($result->success);

        // Heavily customized file should be kept
        $this->assertFileExists($this->tempDir . '/app/Http/Middleware/EncryptCookies.php');
    }

    public function test_verify_passes(): void
    {
        $transformer = new SlimSkeletonTransformer();
        $transformer->execute($this->tempDir);

        $verification = $transformer->verify($this->tempDir);

        $this->assertTrue($verification->passed);
        $this->assertSame('slim-skeleton-cleanup', $verification->stepId);
        $this->assertNotEmpty($verification->checks);
    }

    public function test_rollback_returns_false(): void
    {
        $transformer = new SlimSkeletonTransformer();

        $this->assertFalse($transformer->rollback($this->tempDir, new RollbackData('none')));
    }

    public function test_execute_returns_diff(): void
    {
        $transformer = new SlimSkeletonTransformer();
        $result = $transformer->execute($this->tempDir);

        $this->assertNotNull($result->diff);
        $this->assertStringContainsString('Removed', $result->diff);
    }

    public function test_execute_on_empty_directory(): void
    {
        $emptyDir = sys_get_temp_dir() . '/upgrade-pilot-empty-slim-exec-' . uniqid();
        mkdir($emptyDir, 0755, true);

        try {
            $transformer = new SlimSkeletonTransformer();
            $result = $transformer->execute($emptyDir);

            $this->assertTrue($result->success);
            $this->assertEmpty($result->filesModified);
        } finally {
            $this->removeDirectory($emptyDir);
        }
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
                if (! is_dir($target)) {
                    mkdir($target, 0755, true);
                }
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
