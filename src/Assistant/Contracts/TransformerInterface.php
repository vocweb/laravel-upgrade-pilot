<?php

declare(strict_types=1);

namespace vocweb\UpgradePilot\Assistant\Contracts;

use vocweb\UpgradePilot\Assistant\DTOs\RollbackData;
use vocweb\UpgradePilot\Assistant\DTOs\StepResult;
use vocweb\UpgradePilot\Assistant\DTOs\VerificationResult;

interface TransformerInterface
{
    public function id(): string;

    public function description(): string;

    public function upgradeStep(): string;

    public function applicable(string $basePath): bool;

    public function execute(string $basePath): StepResult;

    public function verify(string $basePath): VerificationResult;

    public function rollback(string $basePath, RollbackData $data): bool;
}
