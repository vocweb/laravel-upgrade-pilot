<?php

declare(strict_types=1);

namespace vocweb\UpgradePilot\Fixer;

final class FixResult
{
    public function __construct(
        public readonly string $changeId,
        public readonly string $fixerType,
        public readonly bool $applied,
        public readonly string $description,
        public readonly array $filesModified = [],
        public readonly ?string $diff = null,
        public readonly ?string $error = null,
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
