<?php

namespace vocweb\UpgradePilot\Commands;

use Illuminate\Console\Command;
use vocweb\UpgradePilot\Analysis\AnalysisResult;
use vocweb\UpgradePilot\Analysis\ProjectAnalyzer;
use vocweb\UpgradePilot\Commands\Concerns\OutputCompatibility;

class AnalyzeCommand extends Command
{
    use OutputCompatibility;
    protected $signature = 'upgrade:analyze
        {--target= : Target Laravel major version (e.g., 13)}
        {--json : Output as JSON}
        {--path= : Custom project path}';

    protected $description = 'Analyze your Laravel project for upgrade readiness';

    public function handle(ProjectAnalyzer $analyzer): int
    {
        $target = $this->option('target') ? (int) $this->option('target') : null;
        $basePath = $this->option('path') ?: null;

        $this->outputInfo('Laravel Upgrade Pilot — Analyzing your project...');
        $this->newLine();

        try {
            $result = $analyzer->analyze($target, $basePath);
        } catch (\RuntimeException $e) {
            $this->outputError($e->getMessage());

            return self::FAILURE;
        }

        if ($this->option('json')) {
            $this->line(json_encode($result->toArray(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

            return $result->riskLevel === 'critical' ? self::FAILURE : self::SUCCESS;
        }

        $this->renderHeader($result);
        $this->renderPhpCheck($result);
        $this->renderPackageIssues($result);
        $this->renderBreakingChanges($result);
        $this->renderConfigDiffs($result);
        $this->renderSummary($result);

        return $result->riskLevel === 'critical' ? self::FAILURE : self::SUCCESS;
    }

    protected function renderHeader(AnalysisResult $result): void
    {
        $riskColor = match ($result->riskLevel) {
            'low' => 'green',
            'medium' => 'yellow',
            'high' => 'red',
            'critical' => 'red',
            default => 'white',
        };

        $riskEmoji = match ($result->riskLevel) {
            'low' => '✅',
            'medium' => '⚠️',
            'high' => '🔴',
            'critical' => '🚨',
            default => '❓',
        };

        $this->outputTwoColumnDetail(
            '<fg=cyan;options=bold>Current Version</>',
            "Laravel {$result->currentVersion}"
        );
        $this->outputTwoColumnDetail(
            '<fg=cyan;options=bold>Target Version</>',
            "Laravel {$result->targetMajor}.x"
        );
        $this->outputTwoColumnDetail(
            '<fg=cyan;options=bold>Risk Score</>',
            "{$riskEmoji} <fg={$riskColor};options=bold>{$result->riskScore}/10 (" . strtoupper($result->riskLevel) . ')</>'
        );
        $this->outputTwoColumnDetail(
            '<fg=cyan;options=bold>Estimated Effort</>',
            $result->estimatedEffort
        );
        $this->outputTwoColumnDetail(
            '<fg=cyan;options=bold>Auto-fixable</>',
            round($result->autoFixablePercent) . '%'
        );
        $this->newLine();
    }

    protected function renderPhpCheck(AnalysisResult $result): void
    {
        $this->outputInfo('PHP Compatibility');

        if ($result->phpCompatible) {
            $this->outputTwoColumnDetail(
                "  PHP {$result->phpVersion}",
                '<fg=green>✓ Compatible</> (requires ' . $result->requiredPhpVersion . '+)'
            );
        } else {
            $this->outputTwoColumnDetail(
                "  PHP {$result->phpVersion}",
                '<fg=red>✗ Incompatible</> (requires ' . $result->requiredPhpVersion . '+)'
            );
        }

        if (! empty($result->missingExtensions)) {
            foreach ($result->missingExtensions as $ext) {
                $this->outputTwoColumnDetail(
                    "  ext-{$ext}",
                    '<fg=yellow>⚠ Missing (recommended)</>'
                );
            }
        }

        $this->newLine();
    }

    protected function renderPackageIssues(AnalysisResult $result): void
    {
        if ($result->packageIssues->isEmpty()) {
            $this->outputInfo('Package Compatibility — <fg=green>All packages compatible</>');
            $this->newLine();

            return;
        }

        $this->outputInfo("Package Compatibility — {$result->packageIssues->count()} issue(s)");

        foreach ($result->packageIssues as $pkg) {
            $icon = match ($pkg['status']) {
                'incompatible' => '<fg=red>✗</>',
                'abandoned' => '<fg=red>⚡</>',
                'needs_upgrade' => '<fg=yellow>↑</>',
                'unknown' => '<fg=gray>?</>',
                default => '<fg=green>✓</>',
            };

            $detail = "<fg=gray>{$pkg['current_version']}</>";
            if (! empty($pkg['latest_version'])) {
                $detail .= " → <fg=white>{$pkg['latest_version']}</>";
            }

            $this->outputTwoColumnDetail(
                "  {$icon} {$pkg['name']} {$detail}",
                "<fg=gray>{$pkg['message']}</>"
            );

            if (! empty($pkg['replacement'])) {
                $this->line("       <fg=cyan>→ Alternative: {$pkg['replacement']}</>");
            }
        }

        $this->newLine();
    }

    protected function renderBreakingChanges(AnalysisResult $result): void
    {
        if ($result->breakingChanges->isEmpty()) {
            $this->outputInfo('Breaking Changes — <fg=green>None detected</>');
            $this->newLine();

            return;
        }

        $high = $result->highSeverityCount();
        $medium = $result->mediumSeverityCount();
        $low = $result->lowSeverityCount();

        $this->outputInfo("Breaking Changes — {$result->breakingChanges->count()} found");

        if ($high > 0) {
            $this->line("  <fg=red;options=bold>🔴 HIGH ({$high})</>");
            foreach ($result->breakingChanges->where('severity', 'high') as $change) {
                $this->renderChange($change);
            }
        }

        if ($medium > 0) {
            $this->line("  <fg=yellow;options=bold>🟡 MEDIUM ({$medium})</>");
            foreach ($result->breakingChanges->where('severity', 'medium') as $change) {
                $this->renderChange($change);
            }
        }

        if ($low > 0) {
            $this->line("  <fg=green;options=bold>🟢 LOW ({$low})</>");
            foreach ($result->breakingChanges->where('severity', 'low') as $change) {
                $this->renderChange($change);
            }
        }

        $this->newLine();
    }

    protected function renderChange(array $change): void
    {
        $title = $change['title'] ?? $change['id'] ?? 'Unknown';
        $matchCount = $change['match_count'] ?? 0;
        $autoFix = ! empty($change['auto_fix']) ? ' <fg=cyan>[auto-fixable]</>' : '';

        $this->line("     • {$title}" . ($matchCount > 0 ? " <fg=gray>({$matchCount} occurrences)</>" : '') . $autoFix);

        if (! empty($change['description'])) {
            $this->line("       <fg=gray>{$change['description']}</>");
        }

        // Show first 3 affected files
        $files = $change['matched_files'] ?? [];
        foreach (array_slice($files, 0, 3) as $file) {
            $firstLine = ! empty($file['matches']) ? ':' . $file['matches'][0]['line'] : '';
            $this->line("       <fg=gray>→ {$file['file']}{$firstLine}</>");
        }
        if (count($files) > 3) {
            $more = count($files) - 3;
            $this->line("       <fg=gray>→ ...and {$more} more file(s)</>");
        }
    }

    protected function renderConfigDiffs(AnalysisResult $result): void
    {
        $structural = $result->configDiffs->whereIn('type', ['structure_change', 'dependency']);
        if ($structural->isEmpty()) {
            return;
        }

        $this->outputInfo("Structure Changes — {$structural->count()} found");

        foreach ($structural as $diff) {
            $icon = match ($diff['severity']) {
                'high' => '<fg=red>🔴</>',
                'medium' => '<fg=yellow>🟡</>',
                default => '<fg=gray>🔵</>',
            };
            $this->line("  {$icon} <fg=white>{$diff['file']}</>");
            $this->line("     <fg=gray>{$diff['message']}</>");
        }

        $this->newLine();
    }

    protected function renderSummary(AnalysisResult $result): void
    {
        $this->line("Current Laravel version: <fg=cyan>{$result->currentVersion}</> => Target Laravel version: <fg=green>{$result->targetMajor}.x</>");
        $this->newLine();
        $this->outputInfo('Summary');

        $rows = [
            ['Breaking Changes', $result->stats['total_breaking_changes']],
            ['Deprecations', $result->stats['total_deprecations']],
            ['Package Issues', $result->stats['total_package_issues']],
            ['Files Affected', $result->stats['files_affected']],
            ['Packages Scanned', $result->stats['packages_scanned']],
        ];

        $this->table(['Check', 'Count'], $rows);

        $this->newLine();
        $this->outputInfo('Next steps:');
        $this->line('  1. Run <fg=cyan>php artisan upgrade:report --format=html</> for detailed file-by-file report');
        $this->line('  2. Fix <fg=red>HIGH</> severity issues first');
        $this->line('  3. Update incompatible packages');
        $this->line('  4. Review config changes');
        $this->line("  5. Run <fg=cyan>php artisan upgrade:check</> after upgrading to verify");
    }
}
