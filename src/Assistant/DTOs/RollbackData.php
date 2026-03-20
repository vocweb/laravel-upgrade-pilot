<?php

declare(strict_types=1);

namespace vocweb\UpgradePilot\Assistant\DTOs;

final class RollbackData
{
    public function __construct(
        public readonly string $strategy,
        public readonly array $metadata = [],
    ) {}

    public function toArray(): array
    {
        return [
            'strategy' => $this->strategy,
            'metadata' => $this->metadata,
        ];
    }

    public static function fromArray(array $data): self
    {
        return new self(
            strategy: $data['strategy'],
            metadata: $data['metadata'] ?? [],
        );
    }
}
