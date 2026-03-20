<?php

namespace vocweb\UpgradePilot\Analysis;

use Illuminate\Support\Collection;

class RiskCalculator
{
    protected array $thresholds;

    protected const DEFAULT_THRESHOLDS = [
        'low' => 3.0,
        'medium' => 6.0,
        'high' => 8.0,
    ];

    public function __construct(?array $thresholds = null)
    {
        $this->thresholds = $thresholds ?? (function_exists('config') && app()->bound('config')
            ? config('upgrade-pilot.risk_thresholds') ?? self::DEFAULT_THRESHOLDS
            : self::DEFAULT_THRESHOLDS);
    }

    /**
     * Calculate overall risk score (0-10 scale).
     */
    public function calculate(
        bool $phpCompatible,
        Collection $breakingChanges,
        Collection $packageIssues,
        Collection $deprecations,
        int $versionGap,
    ): float {
        $score = 0.0;

        // PHP incompatibility is a showstopper
        if (! $phpCompatible) {
            $score += 3.0;
        }

        // Breaking changes weighted by severity
        $highCount = $breakingChanges->where('severity', 'high')->count();
        $mediumCount = $breakingChanges->where('severity', 'medium')->count();
        $lowCount = $breakingChanges->where('severity', 'low')->count();

        $score += min($highCount * 0.8, 3.0);
        $score += min($mediumCount * 0.3, 1.5);
        $score += min($lowCount * 0.1, 0.5);

        // Package issues
        $incompatible = $packageIssues->where('status', 'incompatible')->count();
        $abandoned = $packageIssues->where('status', 'abandoned')->count();
        $needsUpgrade = $packageIssues->where('status', 'needs_upgrade')->count();

        $score += min($incompatible * 0.5, 1.5);
        $score += min($abandoned * 0.3, 0.5);
        $score += min($needsUpgrade * 0.1, 0.5);

        // Version gap multiplier (skipping versions increases risk)
        if ($versionGap > 1) {
            $score *= 1.0 + ($versionGap - 1) * 0.15;
        }

        return min(round($score, 1), 10.0);
    }

    /**
     * Get risk level label from score.
     */
    public function getLevel(float $score): string
    {
        if ($score <= $this->thresholds['low']) {
            return 'low';
        }
        if ($score <= $this->thresholds['medium']) {
            return 'medium';
        }
        if ($score <= $this->thresholds['high']) {
            return 'high';
        }

        return 'critical';
    }

    /**
     * Estimate time effort based on analysis results.
     */
    public function estimateEffort(
        Collection $breakingChanges,
        Collection $packageIssues,
        float $autoFixablePercent,
    ): string {
        $manualIssues = $breakingChanges->count() * (1 - $autoFixablePercent / 100);
        $packageWork = $packageIssues->where('status', 'incompatible')->count();

        $hours = ($manualIssues * 0.5) + ($packageWork * 2) + 1; // base 1h for testing

        if ($hours <= 2) {
            return '1-2 hours';
        }
        if ($hours <= 5) {
            return '2-5 hours';
        }
        if ($hours <= 10) {
            return '5-10 hours';
        }
        if ($hours <= 20) {
            return '1-2 days';
        }

        return '3+ days';
    }

    /**
     * Calculate the percentage of issues that can be auto-fixed.
     */
    public function calculateAutoFixable(Collection $breakingChanges): float
    {
        if ($breakingChanges->isEmpty()) {
            return 100.0;
        }

        $fixable = $breakingChanges->filter(fn ($c) => ! empty($c['auto_fix']))->count();

        return ($fixable / $breakingChanges->count()) * 100;
    }
}
