<?php

declare(strict_types=1);

namespace vocweb\UpgradePilot\Tests\Unit\Assistant;

use PHPUnit\Framework\TestCase;
use vocweb\UpgradePilot\Assistant\Contracts\TransformerInterface;
use vocweb\UpgradePilot\Assistant\DTOs\RollbackData;
use vocweb\UpgradePilot\Assistant\DTOs\StepCategory;
use vocweb\UpgradePilot\Assistant\DTOs\StepResult;
use vocweb\UpgradePilot\Assistant\DTOs\VerificationResult;
use vocweb\UpgradePilot\Assistant\Rollback\RollbackManager;
use vocweb\UpgradePilot\Assistant\TransformerSandbox;

class TransformerSandboxTest extends TestCase
{
    private string $tempDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tempDir = sys_get_temp_dir() . '/upgrade-pilot-sandbox-test-' . uniqid();
        mkdir($this->tempDir, 0755, true);

        // Create a file so the backup strategy has something to snapshot
        file_put_contents($this->tempDir . '/config.php', 'original');
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->tempDir);
        parent::tearDown();
    }

    public function test_success_path(): void
    {
        $rollback = new RollbackManager($this->tempDir);
        $sandbox = new TransformerSandbox();

        $transformer = $this->createMock(TransformerInterface::class);
        $transformer->method('id')->willReturn('test-transformer');

        $transformer->expects($this->once())
            ->method('execute')
            ->with($this->tempDir)
            ->willReturn(new StepResult(
                stepId: 'test-transformer',
                category: StepCategory::Transformation,
                success: true,
                description: 'Applied successfully',
                rollbackData: new RollbackData('none'),
                filesModified: ['config.php'],
            ));

        $transformer->expects($this->once())
            ->method('verify')
            ->with($this->tempDir)
            ->willReturn(new VerificationResult(
                stepId: 'test-transformer',
                passed: true,
                checks: ['syntax_valid'],
            ));

        $result = $sandbox->execute($transformer, $this->tempDir, $rollback);

        $this->assertTrue($result->success);
        $this->assertSame('test-transformer', $result->stepId);
        $this->assertSame('file_backup', $result->rollbackData->strategy);
    }

    public function test_auto_rollback_on_execution_failure(): void
    {
        $rollback = new RollbackManager($this->tempDir);
        $sandbox = new TransformerSandbox();

        $transformer = $this->createMock(TransformerInterface::class);
        $transformer->method('id')->willReturn('failing-transformer');

        $transformer->expects($this->once())
            ->method('execute')
            ->with($this->tempDir)
            ->willReturnCallback(function (string $basePath): StepResult {
                // Simulate modifying the file during execution
                file_put_contents($basePath . '/config.php', 'modified');

                return new StepResult(
                    stepId: 'failing-transformer',
                    category: StepCategory::Transformation,
                    success: false,
                    description: 'Execution failed',
                    rollbackData: new RollbackData('none'),
                    error: 'Could not parse config file',
                );
            });

        $transformer->expects($this->never())->method('verify');

        $result = $sandbox->execute($transformer, $this->tempDir, $rollback);

        $this->assertFalse($result->success);
        $this->assertSame('Could not parse config file', $result->error);

        // File should be rolled back to original
        $this->assertSame('original', file_get_contents($this->tempDir . '/config.php'));
    }

    public function test_auto_rollback_on_throwable(): void
    {
        $rollback = new RollbackManager($this->tempDir);
        $sandbox = new TransformerSandbox();

        $transformer = $this->createMock(TransformerInterface::class);
        $transformer->method('id')->willReturn('throwing-transformer');

        $transformer->expects($this->once())
            ->method('execute')
            ->with($this->tempDir)
            ->willReturnCallback(function (string $basePath): never {
                // Simulate modifying the file before throwing
                file_put_contents($basePath . '/config.php', 'corrupted');

                throw new \RuntimeException('Unexpected error during transformation');
            });

        $result = $sandbox->execute($transformer, $this->tempDir, $rollback);

        $this->assertFalse($result->success);
        $this->assertSame('Unexpected error during transformation', $result->error);

        // File should be rolled back to original
        $this->assertSame('original', file_get_contents($this->tempDir . '/config.php'));
    }

    public function test_auto_rollback_on_verification_failure(): void
    {
        $rollback = new RollbackManager($this->tempDir);
        $sandbox = new TransformerSandbox();

        $transformer = $this->createMock(TransformerInterface::class);
        $transformer->method('id')->willReturn('verify-fail-transformer');

        $transformer->expects($this->once())
            ->method('execute')
            ->with($this->tempDir)
            ->willReturnCallback(function (string $basePath): StepResult {
                // Simulate modifying the file during execution
                file_put_contents($basePath . '/config.php', 'bad-transform');

                return new StepResult(
                    stepId: 'verify-fail-transformer',
                    category: StepCategory::Transformation,
                    success: true,
                    description: 'Applied changes',
                    rollbackData: new RollbackData('none'),
                    filesModified: ['config.php'],
                );
            });

        $transformer->expects($this->once())
            ->method('verify')
            ->with($this->tempDir)
            ->willReturn(new VerificationResult(
                stepId: 'verify-fail-transformer',
                passed: false,
                checks: ['syntax_invalid'],
                error: 'Syntax check failed',
            ));

        $result = $sandbox->execute($transformer, $this->tempDir, $rollback);

        $this->assertFalse($result->success);
        $this->assertStringContainsString('Verification failed', $result->error);
        $this->assertStringContainsString('Syntax check failed', $result->error);

        // File should be rolled back to original
        $this->assertSame('original', file_get_contents($this->tempDir . '/config.php'));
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
