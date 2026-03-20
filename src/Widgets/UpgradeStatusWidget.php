<?php

declare(strict_types=1);

namespace vocweb\UpgradePilot\Widgets;

use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Cache;

class UpgradeStatusWidget
{
    protected int $cacheTtl = 3600;

    /**
     * Get the upgrade status data (cached).
     *
     * @return array{
     *     available: bool,
     *     current_version: ?string,
     *     target_major: ?int,
     *     risk_score: float,
     *     risk_level: string,
     *     breaking_changes: int,
     *     package_issues: int,
     *     auto_fixable_percent: float,
     *     estimated_effort: string,
     *     color: string,
     * }
     */
    public function getData(): array
    {
        $fetchData = function () {
            try {
                $analyzer = app(\vocweb\UpgradePilot\Analysis\ProjectAnalyzer::class);
                $result = $analyzer->analyze();

                return [
                    'available' => true,
                    'current_version' => $result->currentVersion,
                    'target_major' => $result->targetMajor,
                    'risk_score' => $result->riskScore,
                    'risk_level' => $result->riskLevel,
                    'breaking_changes' => $result->breakingChanges->count(),
                    'package_issues' => $result->packageIssues->count(),
                    'auto_fixable_percent' => round($result->autoFixablePercent, 1),
                    'estimated_effort' => $result->estimatedEffort,
                    'color' => match ($result->riskLevel) {
                        'low' => 'success',
                        'medium' => 'warning',
                        'high' => 'danger',
                        'critical' => 'danger',
                        default => 'gray',
                    },
                ];
            } catch (\Throwable) {
                return $this->unavailableData();
            }
        };

        try {
            return Cache::remember('upgrade-pilot:widget-data', $this->cacheTtl, $fetchData);
        } catch (\Throwable) {
            // Cache facade not available (e.g., outside Laravel)
            return $fetchData();
        }
    }

    /**
     * Return default data when analysis is unavailable.
     */
    protected function unavailableData(): array
    {
        return [
            'available' => false,
            'current_version' => null,
            'target_major' => null,
            'risk_score' => 0,
            'risk_level' => 'unknown',
            'breaking_changes' => 0,
            'package_issues' => 0,
            'auto_fixable_percent' => 0,
            'estimated_effort' => '-',
            'color' => 'gray',
        ];
    }

    /**
     * Clear the cached widget data.
     */
    public function clearCache(): void
    {
        Cache::forget('upgrade-pilot:widget-data');
    }

    /**
     * Render the widget as HTML (for non-Filament usage).
     */
    public function toHtml(): string
    {
        $data = $this->getData();

        if (!$data['available']) {
            return '<div style="padding:1rem;background:#f8fafc;border-radius:8px;border:1px solid #e2e8f0"><p style="color:#64748b">Upgrade Pilot: Unable to analyze project</p></div>';
        }

        $colorMap = [
            'success' => ['bg' => '#f0fdf4', 'border' => '#86efac', 'text' => '#166534'],
            'warning' => ['bg' => '#fefce8', 'border' => '#fde047', 'text' => '#854d0e'],
            'danger' => ['bg' => '#fef2f2', 'border' => '#fca5a5', 'text' => '#991b1b'],
            'gray' => ['bg' => '#f8fafc', 'border' => '#e2e8f0', 'text' => '#64748b'],
        ];
        $colors = $colorMap[$data['color']] ?? $colorMap['gray'];

        return <<<HTML
        <div style="padding:1.25rem;background:{$colors['bg']};border-radius:8px;border:1px solid {$colors['border']};font-family:sans-serif">
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:0.75rem">
                <h3 style="margin:0;font-size:0.95rem;font-weight:600;color:{$colors['text']}">Upgrade Pilot</h3>
                <span style="font-size:1.5rem;font-weight:700;color:{$colors['text']}">{$data['risk_score']}/10</span>
            </div>
            <p style="margin:0 0 0.5rem;font-size:0.85rem;color:#475569">
                Laravel {$data['current_version']} → {$data['target_major']}.x
                · Risk: <strong>{$data['risk_level']}</strong>
            </p>
            <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:0.5rem;font-size:0.8rem;color:#64748b">
                <div>Breaking: <strong>{$data['breaking_changes']}</strong></div>
                <div>Packages: <strong>{$data['package_issues']}</strong></div>
                <div>Auto-fix: <strong>{$data['auto_fixable_percent']}%</strong></div>
            </div>
            <p style="margin:0.75rem 0 0;font-size:0.8rem;color:#64748b">Effort: {$data['estimated_effort']}</p>
        </div>
        HTML;
    }
}
