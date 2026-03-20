<?php

declare(strict_types=1);

namespace vocweb\UpgradePilot\Fixer;

final readonly class FixResult
{
    public function __construct(
        public string $changeId,
        public string $fixerType,
        public bool $applied,
        public string $description,
        public array $filesModified = [],
        public ?string $diff = null,
        public ?string $error = null,
    ) {}

    public function toArray(): array
    {
        return [
            'change_id' => $this->changeId,
            'fixer_type' => $this->fixerType,
            'applied' => $this->applied,
            'description' => $this->description,
            'files_modified' => $this->filesModified,
            'diff' => $this->diff,
            'error' => $this->error,
        ];
    }
}
