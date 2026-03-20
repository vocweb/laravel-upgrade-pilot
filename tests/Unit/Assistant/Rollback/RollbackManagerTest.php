<?php

declare(strict_types=1);

namespace vocweb\UpgradePilot\Tests\Unit\Assistant\Rollback;

use PHPUnit\Framework\TestCase;
use vocweb\UpgradePilot\Assistant\Rollback\RollbackManager;

class RollbackManagerTest extends TestCase
{
    private string $tempDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tempDir = sys_get_temp_dir() . '/upgrade-pilot-test-' . uniqid();
        mkdir($this->tempDir, 0755, true);
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->tempDir);
        parent::tearDown();
    }

    public function test_resolves_file_backup_when_no_git(): void
    {
        $manager = new RollbackManager($this->tempDir);

        $this->assertSame('file_backup', $manager->strategyName());
    }

    public function test_resolves_git_when_git_repo_clean(): void
    {
        // Initialize a git repo with a clean working tree
        $this->initGitRepo($this->tempDir);

        $manager = new RollbackManager($this->tempDir);

        $this->assertSame('git', $manager->strategyName());
    }

    public function test_resolves_file_backup_when_git_dirty(): void
    {
        // Initialize a git repo, then make it dirty
        $this->initGitRepo($this->tempDir);

        // Create an untracked file to make the working tree dirty
        file_put_contents($this->tempDir . '/dirty.txt', 'uncommitted changes');

        $manager = new RollbackManager($this->tempDir);

        $this->assertSame('file_backup', $manager->strategyName());
    }

    public function test_snapshot_and_rollback(): void
    {
        // Create project files (no git, so file_backup is used)
        file_put_contents($this->tempDir . '/app.php', 'original content');
        mkdir($this->tempDir . '/src', 0755, true);
        file_put_contents($this->tempDir . '/src/Model.php', 'original model');

        $manager = new RollbackManager($this->tempDir);

        $this->assertSame('file_backup', $manager->strategyName());

        // Take snapshot
        $data = $manager->snapshot('step-e2e');

        $this->assertSame('file_backup', $data->strategy);

        // Modify files
        file_put_contents($this->tempDir . '/app.php', 'modified content');
        file_put_contents($this->tempDir . '/src/Model.php', 'modified model');

        // Rollback
        $result = $manager->rollback($data);

        $this->assertTrue($result);
        $this->assertSame('original content', file_get_contents($this->tempDir . '/app.php'));
        $this->assertSame('original model', file_get_contents($this->tempDir . '/src/Model.php'));

        // Cleanup
        $manager->cleanup();
        $this->assertDirectoryDoesNotExist($this->tempDir . '/.upgrade-pilot/backups');
    }

    private function initGitRepo(string $dir): void
    {
        $cwd = getcwd();
        chdir($dir);

        exec('git init 2>&1');
        exec('git config user.email "test@test.com" 2>&1');
        exec('git config user.name "Test" 2>&1');

        // Need at least one commit for a clean working tree
        file_put_contents($dir . '/README.md', 'init');
        exec('git add -A 2>&1');
        exec('git commit -m "initial commit" 2>&1');

        chdir($cwd);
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
