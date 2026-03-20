<?php

namespace vocweb\UpgradePilot\Analysis;

use Illuminate\Support\Collection;

class AnalysisResult
{
    public function __construct(
        public readonly string $currentVersion,
        public readonly int $currentMajor,
        public readonly int $targetMajor,
        public readonly string $phpVersion,
        public readonly string $requiredPhpVersion,
        public readonly bool $phpCompatible,
        public readonly float $riskScore,
        public readonly string $riskLevel,
        public readonly Collection $breakingChanges,
        public readonly Collection $packageIssues,
        public readonly Collection $deprecations,
        public readonly Collection $configDiffs,
        public readonly array $stats,
        public readonly float $autoFixablePercent,
        public readonly string $estimatedEffort,
        public readonly array $missingExtensions,
    ) {}

    public function toArray(): array
    {
        return [
            'current_version' => $this->currentVersion,
            'current_major' => $this->currentMajor,
            'target_major' => $this->targetMajor,
            'php_version' => $this->phpVersion,
            'required_php_version' => $this->requiredPhpVersion,
            'php_compatible' => $this->phpCompatible,
            'risk_score' => round($this->riskScore, 1),
            'risk_level' => $this->riskLevel,
            'breaking_changes' => $this->breakingChanges->toArray(),
            'package_issues' => $this->packageIssues->toArray(),
            'deprecations' => $this->deprecations->toArray(),
            'config_diffs' => $this->configDiffs->toArray(),
            'stats' => $this->stats,
            'auto_fixable_percent' => round($this->autoFixablePercent, 1),
            'estimated_effort' => $this->estimatedEffort,
            'missing_extensions' => $this->missingExtensions,
        ];
    }

    public function highSeverityCount(): int
    {
        return $this->breakingChanges->where('severity', 'high')->count();
    }

    public function mediumSeverityCount(): int
    {
        return $this->breakingChanges->where('severity', 'medium')->count();
    }

    public function lowSeverityCount(): int
    {
        return $this->breakingChanges->where('severity', 'low')->count();
    }

    public function totalIssues(): int
    {
        return $this->breakingChanges->count()
            + $this->packageIssues->count()
            + $this->deprecations->count();
    }
}
