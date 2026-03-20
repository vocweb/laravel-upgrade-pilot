<?php

declare(strict_types=1);

namespace vocweb\UpgradePilot\Assistant\Rollback;

use vocweb\UpgradePilot\Assistant\Contracts\RollbackStrategyInterface;
use vocweb\UpgradePilot\Assistant\DTOs\RollbackData;

final class FileBackupStrategy implements RollbackStrategyInterface
{
    /** @var list<string> */
    private const EXCLUDED_DIRS = [
        '.upgrade-pilot',
        'vendor',
        'node_modules',
        '.git',
    ];

    public function name(): string
    {
        return 'file_backup';
    }

    public function available(string $basePath): bool
    {
        return true;
    }

    public function snapshot(string $basePath, string $stepId): RollbackData
    {
        $backupPath = $basePath . '/.upgrade-pilot/backups/' . $stepId;

        if (! is_dir($backupPath)) {
            mkdir($backupPath, 0755, true);
        }

        $manifest = ['files' => []];

        $this->copyFiles($basePath, $basePath, $backupPath, $manifest);

        file_put_contents(
            $backupPath . '/manifest.json',
            json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
        );

        return new RollbackData(
            strategy: 'file_backup',
            metadata: ['backup_path' => $backupPath],
        );
    }

    public function rollback(string $basePath, RollbackData $data): bool
    {
        $backupPath = $data->metadata['backup_path'] ?? '';

        if (! is_dir($backupPath)) {
            return false;
        }

        $manifestFile = $backupPath . '/manifest.json';

        if (! is_file($manifestFile)) {
            return false;
        }

        $manifest = json_decode(file_get_contents($manifestFile), true);

        foreach ($manifest['files'] as $relativePath => $hash) {
            $source = $backupPath . '/' . $relativePath;
            $destination = $basePath . '/' . $relativePath;

            if (! is_file($source)) {
                continue;
            }

            $destDir = dirname($destination);

            if (! is_dir($destDir)) {
                mkdir($destDir, 0755, true);
            }

            copy($source, $destination);
        }

        return true;
    }

    public function cleanup(string $basePath): void
    {
        $backupsDir = $basePath . '/.upgrade-pilot/backups';

        if (is_dir($backupsDir)) {
            $this->removeDirectory($backupsDir);
        }
    }

    private function copyFiles(string $basePath, string $currentDir, string $backupPath, array &$manifest): void
    {
        $items = scandir($currentDir);

        if ($items === false) {
            return;
        }

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $fullPath = $currentDir . '/' . $item;
            $relativePath = ltrim(str_replace($basePath, '', $fullPath), '/');

            // Check if this item is in an excluded directory
            if ($this->isExcluded($relativePath)) {
                continue;
            }

            if (is_dir($fullPath)) {
                $this->copyFiles($basePath, $fullPath, $backupPath, $manifest);
            } elseif (is_file($fullPath)) {
                $backupFile = $backupPath . '/' . $relativePath;
                $backupDir = dirname($backupFile);

                if (! is_dir($backupDir)) {
                    mkdir($backupDir, 0755, true);
                }

                copy($fullPath, $backupFile);
                $manifest['files'][$relativePath] = md5_file($fullPath);
            }
        }
    }

    private function isExcluded(string $relativePath): bool
    {
        foreach (self::EXCLUDED_DIRS as $excluded) {
            if (str_starts_with($relativePath, $excluded . '/') || $relativePath === $excluded) {
                return true;
            }
        }

        return false;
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
