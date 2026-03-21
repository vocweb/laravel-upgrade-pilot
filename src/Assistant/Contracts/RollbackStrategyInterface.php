<?php

declare(strict_types=1);

namespace vocweb\UpgradePilot\Assistant\Contracts;

use vocweb\UpgradePilot\Assistant\DTOs\RollbackData;

interface RollbackStrategyInterface
{
    public function name(): string;

    public function snapshot(string $basePath, string $stepId): RollbackData;

    public function rollback(string $basePath, RollbackData $data): bool;

    public function available(string $basePath): bool;

    public function cleanup(string $basePath): void;
}
