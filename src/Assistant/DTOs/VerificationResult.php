<?php

declare(strict_types=1);

namespace vocweb\UpgradePilot\Assistant\DTOs;

final class VerificationResult
{
    public function __construct(
        public readonly string $stepId,
        public readonly bool $passed,
        public readonly array $checks = [],
        public readonly array $warnings = [],
        public readonly ?string $error = null,
    ) {}

    public function toArray(): array
    {
        return [
            'step_id' => $this->stepId,
            'passed' => $this->passed,
            'checks' => $this->checks,
            'warnings' => $this->warnings,
            'error' => $this->error,
        ];
    }
}
