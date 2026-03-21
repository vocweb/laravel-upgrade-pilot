<?php

declare(strict_types=1);

namespace vocweb\UpgradePilot\Assistant;

use vocweb\UpgradePilot\Assistant\Contracts\TransformerInterface;
use vocweb\UpgradePilot\Assistant\Contracts\TransformerProviderInterface;

final class TransformerRegistry
{
    /** @var array<string, TransformerInterface> */
    private array $transformers = [];

    public function register(TransformerInterface $transformer): void
    {
        $this->transformers[$transformer->id()] = $transformer;
    }

    public function registerProvider(TransformerProviderInterface $provider): void
    {
        foreach ($provider->transformers() as $transformer) {
            $this->register($transformer);
        }
    }

    public function get(string $id): ?TransformerInterface
    {
        return $this->transformers[$id] ?? null;
    }

    /**
     * @return TransformerInterface[]
     */
    public function forUpgradeStep(string $step): array
    {
        return array_values(array_filter(
            $this->transformers,
            fn (TransformerInterface $t): bool => $t->upgradeStep() === $step,
        ));
    }

    /**
     * @return TransformerInterface[]
     */
    public function applicable(string $upgradeStep, string $basePath): array
    {
        return array_values(array_filter(
            $this->transformers,
            fn (TransformerInterface $t): bool => $t->upgradeStep() === $upgradeStep && $t->applicable($basePath),
        ));
    }

    /**
     * @return array<string, TransformerInterface>
     */
    public function all(): array
    {
        return $this->transformers;
    }
}
