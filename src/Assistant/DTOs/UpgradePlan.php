<?php

declare(strict_types=1);

namespace vocweb\UpgradePilot\Assistant\DTOs;

use vocweb\UpgradePilot\Assistant\Contracts\UpgradeStepInterface;

final class UpgradePlan
{
    /**
     * @param  string  $fromVersion
     * @param  string  $toVersion
     * @param  array<string, UpgradeStepInterface[]>  $phases  Keyed by phase name
     * @param  int  $totalSteps
     * @param  int  $autoFixableSteps
     * @param  string  $estimatedTotalEffort
     */
    public function __construct(
        public readonly string $fromVersion,
        public readonly string $toVersion,
        public readonly array $phases,
        public readonly int $totalSteps,
        public readonly int $autoFixableSteps,
        public readonly string $estimatedTotalEffort,
    ) {}

    public function toArray(): array
    {
        $phases = [];
        foreach ($this->phases as $phaseName => $steps) {
            $phases[$phaseName] = array_map(
                fn (UpgradeStepInterface $step): array => $step->toArray(),
                $steps,
            );
        }

        return [
            'from_version' => $this->fromVersion,
            'to_version' => $this->toVersion,
            'phases' => $phases,
            'total_steps' => $this->totalSteps,
            'auto_fixable_steps' => $this->autoFixableSteps,
            'estimated_total_effort' => $this->estimatedTotalEffort,
        ];
    }
}
