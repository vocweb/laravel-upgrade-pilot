<?php

declare(strict_types=1);

namespace vocweb\UpgradePilot\Assistant\Steps;

use vocweb\UpgradePilot\Assistant\Contracts\TransformerInterface;
use vocweb\UpgradePilot\Assistant\Contracts\UpgradeStepInterface;
use vocweb\UpgradePilot\Assistant\DTOs\RollbackData;
use vocweb\UpgradePilot\Assistant\DTOs\StepCategory;
use vocweb\UpgradePilot\Assistant\DTOs\StepResult;
use vocweb\UpgradePilot\Assistant\DTOs\VerificationResult;

class TransformerStep implements UpgradeStepInterface
{
    public function __construct(
        private readonly array $changeData,
        private readonly TransformerInterface $transformer,
    ) {}

    public function id(): string
    {
        return $this->changeData['id'] ?? $this->transformer->id();
    }

    public function title(): string
    {
        return $this->changeData['title'] ?? $this->transformer->upgradeStep();
    }

    public function description(): string
    {
        return $this->changeData['description'] ?? $this->transformer->description();
    }

    public function severity(): string
    {
        return $this->changeData['severity'] ?? 'medium';
    }

    public function category(): StepCategory
    {
        return StepCategory::Transformation;
    }

    public function estimatedEffort(): string
    {
        return '5-10 min';
    }

    public function execute(string $basePath): StepResult
    {
        return $this->transformer->execute($basePath);
    }

    public function verify(string $basePath): VerificationResult
    {
        return $this->transformer->verify($basePath);
    }

    public function rollback(string $basePath, RollbackData $data): bool
    {
        return $this->transformer->rollback($basePath, $data);
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id(),
            'title' => $this->title(),
            'severity' => $this->severity(),
            'category' => $this->category()->value,
            'estimated_effort' => $this->estimatedEffort(),
            'transformer_id' => $this->transformer->id(),
            'change_data' => $this->changeData,
        ];
    }
}
