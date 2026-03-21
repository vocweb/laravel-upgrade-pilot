<?php

declare(strict_types=1);

namespace vocweb\UpgradePilot\Assistant\Rollback;

use vocweb\UpgradePilot\Assistant\Contracts\RollbackStrategyInterface;
use vocweb\UpgradePilot\Assistant\DTOs\RollbackData;

final class RollbackManager
{
    private readonly RollbackStrategyInterface $strategy;

    public function __construct(
        private readonly string $basePath,
    ) {
        $this->strategy = $this->resolveStrategy();
    }

    public function snapshot(string $stepId): RollbackData
    {
        return $this->strategy->snapshot($this->basePath, $stepId);
    }

    public function rollback(RollbackData $data): bool
    {
        return $this->strategy->rollback($this->basePath, $data);
    }

    public function cleanup(): void
    {
        $this->strategy->cleanup($this->basePath);
    }

    public function strategyName(): string
    {
        return $this->strategy->name();
    }

    private function resolveStrategy(): RollbackStrategyInterface
    {
        $git = new GitStrategy();

        if ($git->available($this->basePath)) {
            return $git;
        }

        return new FileBackupStrategy();
    }
}
