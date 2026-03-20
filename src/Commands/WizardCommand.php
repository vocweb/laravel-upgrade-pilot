<?php

declare(strict_types=1);

namespace vocweb\UpgradePilot\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use vocweb\UpgradePilot\Analysis\AnalysisResult;
use vocweb\UpgradePilot\Analysis\ProjectAnalyzer;
use vocweb\UpgradePilot\Analysis\VersionDetector;
use vocweb\UpgradePilot\BreakingChanges\ChangeDatabase;
use vocweb\UpgradePilot\Fixer\FixerEngine;
use vocweb\UpgradePilot\Report\ReportGenerator;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\error;
use function Laravel\Prompts\info;
use function Laravel\Prompts\note;
use function Laravel\Prompts\select;
use function Laravel\Prompts\spin;
use function Laravel\Prompts\table;
use function Laravel\Prompts\warning;

class WizardCommand extends Command
{
    protected $signature = 'upgrade:wizard';

    protected $description = 'Interactive step-by-step upgrade wizard';

    public function handle(
        ProjectAnalyzer $analyzer,
        VersionDetector $detector,
        ChangeDatabase $changeDatabase,
        FixerEngine $fixer,
        ReportGenerator $reportGenerator,
    ): int {
        $this->newLine();
        info('🚀 Laravel Upgrade Pilot — Interactive Wizard');
        $this->newLine();

        // Step 1: Detect current version
        $basePath = base_path();
        $currentVersion = $detector->detectLaravelVersion($basePath);

        if (!$currentVersion) {
            error('Could not detect current Laravel version. Is this a Laravel project?');
            return self::FAILURE;
        }

        $currentMajor = $detector->getMajorVersion($currentVersion);
        info("📌 Current version: Laravel {$currentVersion}");

        // Step 2: Select target version
        $latestTarget = $changeDatabase->getLatestTargetVersion();
        $options = [];
        for ($v = $currentMajor + 1; $v <= $latestTarget; $v++) {
            $label = "Laravel {$v}.x";
            if ($v === $currentMajor + 1) {
                $label .= ' (next version — recommended)';
            }
            if ($v === $latestTarget) {
                $label .= ' (latest available)';
            }
            $options[$v] = $label;
        }

        if (empty($options)) {
            info('✅ You are already on the latest supported version!');
            return self::SUCCESS;
        }

        $targetMajor = (int) select(
            label: 'Which Laravel version do you want to upgrade to?',
            options: $options,
            default: (string) ($currentMajor + 1),
        );

        $this->newLine();

        // Step 3: Run analysis
        $result = spin(
            callback: fn () => $analyzer->analyze($targetMajor, $basePath),
            message: 'Analyzing your project...',
        );

        // Step 4: Show risk summary
        $this->renderRiskSummary($result);

        // Step 5: Show breaking changes overview
        if ($result->breakingChanges->isNotEmpty()) {
            $this->renderBreakingChangesTable($result);
        }

        // Step 6: Show package issues
        if ($result->packageIssues->isNotEmpty()) {
            $this->renderPackageIssuesTable($result);
        }

        // Step 7: Auto-fix prompt
        $autoFixableCount = $result->breakingChanges->filter(
            fn ($c) => !empty($c['auto_fix']) && ($c['auto_fix']['type'] ?? '') !== 'manual'
        )->count();

        if ($autoFixableCount > 0) {
            $this->newLine();
            $applyFixes = confirm(
                label: "Apply {$autoFixableCount} auto-fixable change(s)?",
                default: false,
                hint: 'This will modify your source files. Make sure you have committed your changes first.',
            );

            if ($applyFixes) {
                $this->newLine();
                $fixResults = spin(
                    callback: fn () => $fixer->apply($result->breakingChanges, $basePath),
                    message: 'Applying auto-fixes...',
                );

                $applied = $fixResults->filter(fn ($r) => $r->applied)->count();
                $failed = $fixResults->filter(fn ($r) => !$r->applied)->count();

                $this->newLine();
                info("✅ {$applied} fix(es) applied successfully.");
                if ($failed > 0) {
                    warning("⚠ {$failed} fix(es) could not be applied. Review manually.");
                }

                // Show applied fixes
                foreach ($fixResults as $fixResult) {
                    $icon = $fixResult->applied ? '✅' : '❌';
                    $this->line("  {$icon} [{$fixResult->changeId}] {$fixResult->description}");
                }
            }
        }

        // Step 8: Show remaining manual fixes
        $manualChanges = $result->breakingChanges->filter(
            fn ($c) => empty($c['auto_fix']) || ($c['auto_fix']['type'] ?? '') === 'manual'
        );

        if ($manualChanges->isNotEmpty()) {
            $this->newLine();
            warning("📋 Manual changes required ({$manualChanges->count()}):");
            $this->newLine();

            $index = 1;
            foreach ($manualChanges as $change) {
                $severityIcon = match ($change['severity'] ?? 'low') {
                    'high' => '🔴',
                    'medium' => '🟡',
                    default => '🟢',
                };
                $this->line("  {$index}. {$severityIcon} <options=bold>{$change['title']}</>");
                if (!empty($change['description'])) {
                    $this->line("     <fg=gray>{$change['description']}</>");
                }
                if (!empty($change['manual_steps'])) {
                    foreach ($change['manual_steps'] as $step) {
                        $this->line("     <fg=cyan>→ {$step}</>");
                    }
                }
                if (!empty($change['docs_url'])) {
                    $this->line("     <fg=blue>📖 {$change['docs_url']}</>");
                }
                $this->newLine();
                $index++;
            }
        }

        // Step 9: Generate report
        $generateReport = confirm(
            label: 'Generate a detailed report file?',
            default: true,
        );

        if ($generateReport) {
            $format = select(
                label: 'Report format:',
                options: [
                    'html' => 'HTML (visual, open in browser)',
                    'markdown' => 'Markdown (for documentation)',
                    'json' => 'JSON (for automation)',
                ],
                default: 'html',
            );

            $outputDir = config('upgrade-pilot.report.output_path') ?? storage_path('upgrade-pilot');
            File::ensureDirectoryExists($outputDir);

            $filename = match ($format) {
                'json' => 'upgrade-report.json',
                'markdown' => 'upgrade-report.md',
                default => 'upgrade-report.html',
            };
            $outputPath = $outputDir . '/' . $filename;

            $content = match ($format) {
                'json' => $reportGenerator->toJson($result),
                'markdown' => $reportGenerator->toMarkdown($result),
                default => $reportGenerator->toHtml($result),
            };

            File::put($outputPath, $content);
            $this->newLine();
            info("📄 Report saved: {$outputPath}");
            if ($format === 'html') {
                note("Open in browser: file://{$outputPath}");
            }
        }

        // Final summary
        $this->newLine();
        info('🏁 Wizard complete!');
        $this->newLine();

        $nextSteps = [
            'Review and address all manual changes listed above',
            'Update your composer.json: composer require laravel/framework:^' . $targetMajor . '.0',
            'Run: composer update',
            'Run your test suite: php artisan test',
            'Re-run analysis to verify: php artisan upgrade:analyze --target=' . $targetMajor,
        ];

        note('Next steps:');
        foreach ($nextSteps as $i => $step) {
            $this->line('  ' . ($i + 1) . '. ' . $step);
        }
        $this->newLine();

        return self::SUCCESS;
    }

    protected function renderRiskSummary(AnalysisResult $result): void
    {
        $riskEmoji = match ($result->riskLevel) {
            'low' => '✅',
            'medium' => '⚠️',
            'high' => '🔴',
            'critical' => '🚨',
            default => '❓',
        };

        table(
            headers: ['Metric', 'Value'],
            rows: [
                ['Upgrade Path', "Laravel {$result->currentMajor} → {$result->targetMajor}"],
                ['Risk Score', "{$riskEmoji} {$result->riskScore}/10 (" . strtoupper($result->riskLevel) . ')'],
                ['Breaking Changes', (string) $result->breakingChanges->count()],
                ['Package Issues', (string) $result->packageIssues->count()],
                ['Auto-fixable', round($result->autoFixablePercent) . '%'],
                ['Estimated Effort', $result->estimatedEffort],
            ],
        );
    }

    protected function renderBreakingChangesTable(AnalysisResult $result): void
    {
        $this->newLine();
        warning("⚠ Breaking Changes ({$result->breakingChanges->count()}):");

        $rows = [];
        foreach ($result->breakingChanges as $change) {
            $severityIcon = match ($change['severity'] ?? 'low') {
                'high' => '🔴 HIGH',
                'medium' => '🟡 MED',
                default => '🟢 LOW',
            };
            $fix = !empty($change['auto_fix']) && ($change['auto_fix']['type'] ?? '') !== 'manual'
                ? '✅ auto'
                : '🔧 manual';
            $rows[] = [
                $severityIcon,
                mb_substr($change['title'] ?? $change['id'], 0, 50),
                (string) ($change['match_count'] ?? 0),
                $fix,
            ];
        }

        table(
            headers: ['Severity', 'Issue', 'Hits', 'Fix'],
            rows: $rows,
        );
    }

    protected function renderPackageIssuesTable(AnalysisResult $result): void
    {
        $this->newLine();
        warning("📦 Package Issues ({$result->packageIssues->count()}):");

        $rows = [];
        foreach ($result->packageIssues->take(10) as $pkg) {
            $statusIcon = match ($pkg['status']) {
                'incompatible' => '❌',
                'abandoned' => '💀',
                'needs_upgrade' => '⬆️',
                default => '❓',
            };
            $rows[] = [
                "{$statusIcon} {$pkg['name']}",
                $pkg['current_version'] ?? '-',
                $pkg['status'],
                mb_substr($pkg['message'] ?? '', 0, 40),
            ];
        }

        table(
            headers: ['Package', 'Version', 'Status', 'Note'],
            rows: $rows,
        );

        $remaining = $result->packageIssues->count() - 10;
        if ($remaining > 0) {
            note("...and {$remaining} more. Run 'php artisan upgrade:packages' for full list.");
        }
    }
}
