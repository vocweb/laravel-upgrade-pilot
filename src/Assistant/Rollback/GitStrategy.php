<?php

declare(strict_types=1);

namespace vocweb\UpgradePilot\Assistant\Rollback;

use vocweb\UpgradePilot\Assistant\Contracts\RollbackStrategyInterface;
use vocweb\UpgradePilot\Assistant\DTOs\RollbackData;

final class GitStrategy implements RollbackStrategyInterface
{
    public function name(): string
    {
        return 'git';
    }

    public function available(string $basePath): bool
    {
        // Check if basePath is a git repo
        if (! is_dir($basePath . '/.git')) {
            return false;
        }

        // Check if working tree is clean
        $output = [];
        $exitCode = 0;
        exec(
            sprintf('cd %s && git status --porcelain 2>/dev/null', escapeshellarg($basePath)),
            $output,
            $exitCode,
        );

        if ($exitCode !== 0) {
            return false;
        }

        return trim(implode('', $output)) === '';
    }

    public function snapshot(string $basePath, string $stepId): RollbackData
    {
        $cwd = getcwd();
        chdir($basePath);

        exec('git add -A 2>&1');
        exec(sprintf('git commit -m %s 2>&1', escapeshellarg('upgrade-pilot: before ' . $stepId)));

        // Get the current commit hash
        $hash = trim(shell_exec('git rev-parse HEAD 2>/dev/null') ?: '');

        chdir($cwd);

        return new RollbackData(
            strategy: 'git_commit',
            metadata: ['commit_hash' => $hash],
        );
    }

    public function rollback(string $basePath, RollbackData $data): bool
    {
        $hash = $data->metadata['commit_hash'] ?? '';

        if ($hash === '') {
            return false;
        }

        $output = [];
        $exitCode = 0;
        exec(
            sprintf('cd %s && git reset --hard %s 2>&1', escapeshellarg($basePath), escapeshellarg($hash)),
            $output,
            $exitCode,
        );

        return $exitCode === 0;
    }

    public function cleanup(string $basePath): void
    {
        // No-op for git strategy
    }
}
