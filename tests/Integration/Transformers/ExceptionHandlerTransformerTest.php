<?php

declare(strict_types=1);

namespace vocweb\UpgradePilot\Tests\Integration\Transformers;

use PHPUnit\Framework\TestCase;
use vocweb\UpgradePilot\Assistant\DTOs\RollbackData;
use vocweb\UpgradePilot\Assistant\Transformers\ExceptionHandlerTransformer;

class ExceptionHandlerTransformerTest extends TestCase
{
    private string $tempDir;

    private string $fixtureDir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fixtureDir = dirname(__DIR__, 2) . '/Fixtures/laravel10-project';
        $this->tempDir = sys_get_temp_dir() . '/upgrade-pilot-exception-test-' . uniqid();

        $this->copyDirectory($this->fixtureDir, $this->tempDir);

        // Ensure bootstrap directory with L11 style app.php
        if (! is_dir($this->tempDir . '/bootstrap')) {
            mkdir($this->tempDir . '/bootstrap', 0755, true);
        }

        $bootstrapContent = <<<'PHP'
<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        //
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
PHP;
        file_put_contents($this->tempDir . '/bootstrap/app.php', $bootstrapContent);
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->tempDir);
        parent::tearDown();
    }

    public function test_applicable(): void
    {
        $transformer = new ExceptionHandlerTransformer();

        $this->assertTrue($transformer->applicable($this->tempDir));
    }

    public function test_not_applicable(): void
    {
        $emptyDir = sys_get_temp_dir() . '/upgrade-pilot-empty-exception-' . uniqid();
        mkdir($emptyDir, 0755, true);

        try {
            $transformer = new ExceptionHandlerTransformer();
            $this->assertFalse($transformer->applicable($emptyDir));
        } finally {
            $this->removeDirectory($emptyDir);
        }
    }

    public function test_execute_removes_handler(): void
    {
        $transformer = new ExceptionHandlerTransformer();
        $result = $transformer->execute($this->tempDir);

        $this->assertTrue($result->success);
        $this->assertSame('exception-handler-to-bootstrap', $result->stepId);
        $this->assertFileDoesNotExist($this->tempDir . '/app/Exceptions/Handler.php');
    }

    public function test_execute_updates_bootstrap_exceptions(): void
    {
        $transformer = new ExceptionHandlerTransformer();
        $transformer->execute($this->tempDir);

        $content = file_get_contents($this->tempDir . '/bootstrap/app.php');

        $this->assertStringContainsString('withExceptions', $content);
        $this->assertStringContainsString('dontFlash', $content);
        $this->assertStringContainsString('current_password', $content);
    }

    public function test_verify_passes(): void
    {
        $transformer = new ExceptionHandlerTransformer();
        $transformer->execute($this->tempDir);

        $verification = $transformer->verify($this->tempDir);

        $this->assertTrue($verification->passed);
        $this->assertSame('exception-handler-to-bootstrap', $verification->stepId);
        $this->assertNotEmpty($verification->checks);
    }

    public function test_rollback_returns_false(): void
    {
        $transformer = new ExceptionHandlerTransformer();

        $this->assertFalse($transformer->rollback($this->tempDir, new RollbackData('none')));
    }

    public function test_execute_returns_diff(): void
    {
        $transformer = new ExceptionHandlerTransformer();
        $result = $transformer->execute($this->tempDir);

        $this->assertNotNull($result->diff);
        $this->assertStringContainsString('Handler.php', $result->diff);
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
