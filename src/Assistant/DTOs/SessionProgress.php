<?php

declare(strict_types=1);

namespace vocweb\UpgradePilot\Assistant\DTOs;

final class SessionProgress
{
    public function __construct(
        public readonly int $completed,
        public readonly int $skipped,
        public readonly int $failed,
        public readonly int $pending,
        public readonly int $total,
    ) {}

    public function percent(): float
    {
        if ($this->total === 0) {
            return 0.0;
        }

        return round(($this->completed + $this->skipped + $this->failed) / $this->total * 100, 2);
    }

    public function isComplete(): bool
    {
        return $this->pending === 0 && $this->total > 0;
    }

    public function toArray(): array
    {
        return [
            'completed' => $this->completed,
            'skipped' => $this->skipped,
            'failed' => $this->failed,
            'pending' => $this->pending,
            'total' => $this->total,
            'percent' => $this->percent(),
            'is_complete' => $this->isComplete(),
        ];
    }
}
