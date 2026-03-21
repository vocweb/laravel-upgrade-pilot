<?php

declare(strict_types=1);

namespace vocweb\UpgradePilot\Tests\Unit\Assistant\Rollback;

use PHPUnit\Framework\TestCase;
use vocweb\UpgradePilot\Assistant\DTOs\RollbackData;
use vocweb\UpgradePilot\Assistant\Rollback\FileBackupStrategy;

class FileBackupStrategyTest extends TestCase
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

    public function test_name(): void
    {
        $strategy = new FileBackupStrategy();
        $this->assertSame('file_backup', $strategy->name());
    }

    public function test_available_always_true(): void
    {
        $strategy = new FileBackupStrategy();
        $this->assertTrue($strategy->available($this->tempDir));
    }

    public function test_snapshot_creates_backup(): void
    {
        // Create some project files
        file_put_contents($this->tempDir . '/app.php', '<?php echo "hello";');
        mkdir($this->tempDir . '/config', 0755, true);
        file_put_contents($this->tempDir . '/config/app.php', '<?php return [];');

        $strategy = new FileBackupStrategy();
        $data = $strategy->snapshot($this->tempDir, 'step-1');

        $this->assertSame('file_backup', $data->strategy);
        $this->assertArrayHasKey('backup_path', $data->metadata);

        $backupPath = $data->metadata['backup_path'];
        $this->assertDirectoryExists($backupPath);

        // Verify manifest exists
        $this->assertFileExists($backupPath . '/manifest.json');

        // Verify backed up files exist
        $this->assertFileExists($backupPath . '/app.php');
        $this->assertFileExists($backupPath . '/config/app.php');

        // Verify manifest content
        $manifest = json_decode(file_get_contents($backupPath . '/manifest.json'), true);
        $this->assertArrayHasKey('files', $manifest);
        $this->assertArrayHasKey('app.php', $manifest['files']);
        $this->assertArrayHasKey('config/app.php', $manifest['files']);

        // Verify md5 hashes in manifest
        $this->assertSame(md5_file($this->tempDir . '/app.php'), $manifest['files']['app.php']);
    }

    public function test_snapshot_excludes_directories(): void
    {
        // Create files in excluded directories
        file_put_contents($this->tempDir . '/app.php', '<?php echo "hello";');

        mkdir($this->tempDir . '/vendor/autoload', 0755, true);
        file_put_contents($this->tempDir . '/vendor/autoload/autoload.php', '<?php');

        mkdir($this->tempDir . '/node_modules/some-pkg', 0755, true);
        file_put_contents($this->tempDir . '/node_modules/some-pkg/index.js', 'module.exports = {};');

        mkdir($this->tempDir . '/.git/objects', 0755, true);
        file_put_contents($this->tempDir . '/.git/config', '[core]');

        mkdir($this->tempDir . '/.upgrade-pilot/state', 0755, true);
        file_put_contents($this->tempDir . '/.upgrade-pilot/state/session.json', '{}');

        $strategy = new FileBackupStrategy();
        $data = $strategy->snapshot($this->tempDir, 'step-excl');

        $backupPath = $data->metadata['backup_path'];
        $manifest = json_decode(file_get_contents($backupPath . '/manifest.json'), true);

        // Only app.php should be in the manifest
        $this->assertArrayHasKey('app.php', $manifest['files']);
        $this->assertCount(1, $manifest['files']);
    }

    public function test_rollback_restores_files(): void
    {
        // Create original project file
        file_put_contents($this->tempDir . '/app.php', 'original content');
        mkdir($this->tempDir . '/config', 0755, true);
        file_put_contents($this->tempDir . '/config/database.php', 'original db config');

        $strategy = new FileBackupStrategy();
        $data = $strategy->snapshot($this->tempDir, 'step-restore');

        // Modify files after snapshot
        file_put_contents($this->tempDir . '/app.php', 'modified content');
        file_put_contents($this->tempDir . '/config/database.php', 'modified db config');

        // Rollback
        $result = $strategy->rollback($this->tempDir, $data);

        $this->assertTrue($result);
        $this->assertSame('original content', file_get_contents($this->tempDir . '/app.php'));
        $this->assertSame('original db config', file_get_contents($this->tempDir . '/config/database.php'));
    }

    public function test_rollback_returns_false_when_backup_missing(): void
    {
        $strategy = new FileBackupStrategy();
        $data = new RollbackData(
            strategy: 'file_backup',
            metadata: ['backup_path' => '/nonexistent/path'],
        );

        $result = $strategy->rollback($this->tempDir, $data);
        $this->assertFalse($result);
    }

    public function test_cleanup_removes_backup_dir(): void
    {
        // Create a file and take a snapshot so backups directory exists
        file_put_contents($this->tempDir . '/app.php', 'content');

        $strategy = new FileBackupStrategy();
        $strategy->snapshot($this->tempDir, 'step-clean');

        $backupsDir = $this->tempDir . '/.upgrade-pilot/backups';
        $this->assertDirectoryExists($backupsDir);

        $strategy->cleanup($this->tempDir);

        $this->assertDirectoryDoesNotExist($backupsDir);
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
