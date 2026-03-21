<?php

declare(strict_types=1);

namespace vocweb\UpgradePilot\Assistant\Steps;

use vocweb\UpgradePilot\Assistant\Contracts\UpgradeStepInterface;
use vocweb\UpgradePilot\Assistant\DTOs\RollbackData;
use vocweb\UpgradePilot\Assistant\DTOs\StepCategory;
use vocweb\UpgradePilot\Assistant\DTOs\StepResult;
use vocweb\UpgradePilot\Assistant\DTOs\VerificationResult;

class ManualStep implements UpgradeStepInterface
{
    private function __construct(
        private readonly array $changeData,
    ) {}

    public static function fromBreakingChange(array $change): self
    {
        return new self($change);
    }

    public function id(): string
    {
        return $this->changeData['id'] ?? 'unknown';
    }

    public function title(): string
    {
        return $this->changeData['title'] ?? '';
    }

    public function description(): string
    {
        return $this->changeData['description'] ?? '';
    }

    public function severity(): string
    {
        return $this->changeData['severity'] ?? 'medium';
    }

    public function category(): StepCategory
    {
        return StepCategory::Manual;
    }

    public function estimatedEffort(): string
    {
        return '5-15 min';
    }

    public function execute(string $basePath): StepResult
    {
        $manualSteps = $this->changeData['manual_steps'] ?? [];
        $description = $this->description();

        if (! empty($manualSteps)) {
            $stepsList = implode("\n", array_map(
                fn (int $i, string $step): string => ($i + 1) . '. ' . $step,
                array_keys($manualSteps),
                $manualSteps,
            ));
            $description .= "\n\nManual steps required:\n" . $stepsList;
        }

        return new StepResult(
            stepId: $this->id(),
            category: StepCategory::Manual,
            success: true,
            description: $description,
            rollbackData: new RollbackData('none', []),
        );
    }

    public function verify(string $basePath): VerificationResult
    {
        return new VerificationResult(
            stepId: $this->id(),
            passed: true,
            warnings: ['This step requires manual verification.'],
        );
    }

    public function rollback(string $basePath, RollbackData $data): bool
    {
        return true;
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id(),
            'title' => $this->title(),
            'severity' => $this->severity(),
            'category' => $this->category()->value,
            'estimated_effort' => $this->estimatedEffort(),
            'manual_steps' => $this->changeData['manual_steps'] ?? [],
            'change_data' => $this->changeData,
        ];
    }
}
