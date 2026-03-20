<?php

declare(strict_types=1);

namespace vocweb\UpgradePilot\Assistant;

use vocweb\UpgradePilot\Analysis\AnalysisResult;
use vocweb\UpgradePilot\Assistant\Contracts\UpgradeStepInterface;
use vocweb\UpgradePilot\Assistant\DTOs\UpgradePlan;
use vocweb\UpgradePilot\Assistant\Steps\ManualStep;
use vocweb\UpgradePilot\Assistant\Steps\SimpleFixStep;
use vocweb\UpgradePilot\Assistant\Steps\TransformerStep;

final class PlanBuilder
{
    private const SEVERITY_ORDER = [
        'high' => 0,
        'medium' => 1,
        'low' => 2,
    ];

    public function __construct(
        private readonly TransformerRegistry $transformerRegistry,
    ) {}

    public function build(AnalysisResult $result, string $basePath): UpgradePlan
    {
        /** @var array<string, UpgradeStepInterface[]> $phases */
        $phases = [
            'simple_fix' => [],
            'transformation' => [],
            'manual' => [],
        ];

        foreach ($result->breakingChanges as $change) {
            $step = $this->classify($change);

            if ($step === null) {
                continue;
            }

            $phases[$step->category()->value][] = $step;
        }

        // Sort each phase by severity: high → medium → low
        foreach ($phases as $phaseName => $steps) {
            $phases[$phaseName] = $this->sortBySeverity($steps);
        }

        $totalSteps = count($phases['simple_fix'])
            + count($phases['transformation'])
            + count($phases['manual']);

        $autoFixableSteps = count($phases['simple_fix'])
            + count($phases['transformation']);

        return new UpgradePlan(
            fromVersion: $result->currentVersion,
            toVersion: (string) $result->targetMajor,
            phases: $phases,
            totalSteps: $totalSteps,
            autoFixableSteps: $autoFixableSteps,
            estimatedTotalEffort: $result->estimatedEffort,
        );
    }

    private function classify(array $change): ?UpgradeStepInterface
    {
        // 1. If change has `transformer` key → look up in TransformerRegistry
        if (isset($change['transformer'])) {
            $transformer = $this->transformerRegistry->get($change['transformer']);

            if ($transformer !== null) {
                return new TransformerStep($change, $transformer);
            }
        }

        // 2. If change has `auto_fix` key and auto_fix.type !== 'manual'
        if (isset($change['auto_fix']) && ($change['auto_fix']['type'] ?? null) !== 'manual') {
            return SimpleFixStep::fromBreakingChange($change);
        }

        // 3. If change has `manual_steps` key OR detection type is `advisory` OR has match_count > 0 but no auto_fix
        if (
            isset($change['manual_steps'])
            || ($change['detection']['type'] ?? null) === 'advisory'
            || (($change['match_count'] ?? 0) > 0 && ! isset($change['auto_fix']))
        ) {
            return ManualStep::fromBreakingChange($change);
        }

        // 4. Otherwise skip
        return null;
    }

    /**
     * @param  UpgradeStepInterface[]  $steps
     * @return UpgradeStepInterface[]
     */
    private function sortBySeverity(array $steps): array
    {
        usort($steps, function (UpgradeStepInterface $a, UpgradeStepInterface $b): int {
            $orderA = self::SEVERITY_ORDER[$a->severity()] ?? 1;
            $orderB = self::SEVERITY_ORDER[$b->severity()] ?? 1;

            return $orderA <=> $orderB;
        });

        return $steps;
    }
}
