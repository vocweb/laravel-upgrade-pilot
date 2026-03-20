<?php

declare(strict_types=1);

namespace vocweb\UpgradePilot\Assistant\DTOs;

final class StepResult
{
    public function __construct(
        public readonly string $stepId,
        public readonly StepCategory $category,
        public readonly bool $success,
        public readonly string $description,
        public readonly array $filesModified = [],
        public readonly ?string $diff = null,
        public readonly ?string $error = null,
        public readonly ?RollbackData $rollbackData = null,
    ) {}

    public function toArray(): array
    {
        return [
            'step_id' => $this->stepId,
            'category' => $this->category->value,
            'success' => $this->success,
            'description' => $this->description,
            'files_modified' => $this->filesModified,
            'diff' => $this->diff,
            'error' => $this->error,
            'rollback_data' => $this->rollbackData?->toArray(),
        ];
    }
}
