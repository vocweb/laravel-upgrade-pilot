<?php

declare(strict_types=1);

namespace vocweb\UpgradePilot\Assistant\Contracts;

use vocweb\UpgradePilot\Assistant\DTOs\RollbackData;
use vocweb\UpgradePilot\Assistant\DTOs\StepCategory;
use vocweb\UpgradePilot\Assistant\DTOs\StepResult;
use vocweb\UpgradePilot\Assistant\DTOs\VerificationResult;

interface UpgradeStepInterface
{
    public function id(): string;

    public function title(): string;

    public function description(): string;

    public function severity(): string;

    public function category(): StepCategory;

    public function estimatedEffort(): string;

    public function execute(string $basePath): StepResult;

    public function verify(string $basePath): VerificationResult;

    public function rollback(string $basePath, RollbackData $data): bool;

    public function toArray(): array;
}
