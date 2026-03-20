<?php

declare(strict_types=1);

namespace vocweb\UpgradePilot\Commands;

use Illuminate\Console\Command;
use vocweb\UpgradePilot\Analysis\ProjectAnalyzer;
use vocweb\UpgradePilot\Fixer\FixerEngine;
use vocweb\UpgradePilot\Fixer\FixResult;

class FixCommand extends Command
{
    protected $signature = 'upgrade:fix
        {--target= : Target Laravel major version}
        {--dry-run : Preview changes without applying}
        {--path= : Custom project path}';

    protected $description = 'Auto-fix detected breaking changes';

    public function handle(ProjectAnalyzer $analyzer, FixerEngine $fixer): int
    {
        $target = $this->option('target') ? (int) $this->option('target') : null;
        $basePath = $this->option('path') ?: base_path();
        $dryRun = (bool) $this->option('dry-run');

        $this->components->info('Laravel Upgrade Pilot -- Auto-Fixer');
        $this->newLine();

        // 1. Run analysis to get breaking changes
        $this->components->info('Analyzing project for breaking changes...');

        try {
            $result = $analyzer->analyze($target, $basePath);
        } catch (\RuntimeException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        // 2. Filter to auto-fixable changes
        $autoFixable = $result->breakingChanges->filter(
            fn (array $change): bool => ! empty($change['auto_fix']),
        );

        if ($autoFixable->isEmpty()) {
            $this->components->warn('No auto-fixable breaking changes detected.');

            return self::SUCCESS;
        }

        $this->components->info(sprintf(
            'Found %d auto-fixable breaking change(s) out of %d total.',
            $autoFixable->count(),
            $result->breakingChanges->count(),
        ));
        $this->newLine();

        // 3. Dry-run mode: preview changes
        if ($dryRun) {
            return $this->handleDryRun($fixer, $autoFixable, $basePath);
        }

        // 4. Interactive mode: confirm and apply
        return $this->handleApply($fixer, $autoFixable, $basePath);
    }

    /**
     * Handle dry-run mode: preview all fixes and display colored diffs.
     */
    protected function handleDryRun(FixerEngine $fixer, \Illuminate\Support\Collection $changes, string $basePath): int
    {
        $this->components->info('Dry-run mode -- previewing changes without applying.');
        $this->newLine();

        $results = $fixer->preview($changes, $basePath);

        foreach ($results as $fixResult) {
            $this->renderFixResult($fixResult);
        }

        $this->renderSummary($results, dryRun: true);

        return self::SUCCESS;
    }

    /**
     * Handle apply mode: confirm with user, apply fixes, show summary.
     */
    protected function handleApply(FixerEngine $fixer, \Illuminate\Support\Collection $changes, string $basePath): int
    {
        // Show preview first
        $previews = $fixer->preview($changes, $basePath);
        $applicable = $previews->filter(fn (FixResult $r): bool => ! empty($r->diff));

        if ($applicable->isEmpty()) {
            $this->components->warn('No applicable fixes found (search strings not present in matched files).');

            return self::SUCCESS;
        }

        $this->components->info('The following fixes will be applied:');
        $this->newLine();

        foreach ($applicable as $fixResult) {
            $this->renderFixResult($fixResult);
        }

        if (! $this->confirm('Do you want to apply these fixes?')) {
            $this->components->warn('Aborted. No changes were made.');

            return self::SUCCESS;
        }

        $this->newLine();
        $this->components->info('Applying fixes...');
        $this->newLine();

        $results = $fixer->apply($changes, $basePath);

        $this->renderSummary($results, dryRun: false);

        return self::SUCCESS;
    }

    /**
     * Render a single fix result with colored diff output.
     */
    protected function renderFixResult(FixResult $result): void
    {
        $statusIcon = match (true) {
            $result->error !== null => '<fg=red>[ERROR]</>',
            $result->applied => '<fg=green>[APPLIED]</>',
            $result->diff !== null => '<fg=cyan>[PREVIEW]</>',
            default => '<fg=gray>[SKIP]</>',
        };

        $this->line("  {$statusIcon} <fg=white;options=bold>{$result->changeId}</>");
        $this->line("    {$result->description}");

        if ($result->error !== null) {
            $this->line("    <fg=red>Error: {$result->error}</>");
        }

        if ($result->diff !== null) {
            $this->newLine();
            $this->renderDiff($result->diff);
        }

        if (! empty($result->filesModified)) {
            $this->line('    <fg=gray>Files: ' . implode(', ', $result->filesModified) . '</>');
        }

        $this->newLine();
    }

    /**
     * Render a unified diff with colored output.
     */
    protected function renderDiff(string $diff): void
    {
        $lines = explode("\n", $diff);

        foreach ($lines as $line) {
            $coloredLine = match (true) {
                str_starts_with($line, '---') => "<fg=yellow>{$line}</>",
                str_starts_with($line, '+++') => "<fg=yellow>{$line}</>",
                str_starts_with($line, '@@') => "<fg=cyan>{$line}</>",
                str_starts_with($line, '-') => "<fg=red>{$line}</>",
                str_starts_with($line, '+') => "<fg=green>{$line}</>",
                default => "  {$line}",
            };

            $this->line("    {$coloredLine}");
        }
    }

    /**
     * Render a summary of all fix results.
     */
    protected function renderSummary(\Illuminate\Support\Collection $results, bool $dryRun): void
    {
        $this->newLine();

        $applied = $results->filter(fn (FixResult $r): bool => $r->applied)->count();
        $previewed = $results->filter(fn (FixResult $r): bool => ! $r->applied && $r->diff !== null)->count();
        $skipped = $results->filter(fn (FixResult $r): bool => ! $r->applied && $r->diff === null && $r->error === null)->count();
        $errors = $results->filter(fn (FixResult $r): bool => $r->error !== null)->count();

        $allModifiedFiles = $results
            ->flatMap(fn (FixResult $r): array => $r->filesModified)
            ->unique()
            ->values();

        $this->components->info('Summary');

        if ($dryRun) {
            $this->components->twoColumnDetail('Fixes previewed', (string) $previewed);
            $this->components->twoColumnDetail('Fixes skipped', (string) $skipped);
        } else {
            $this->components->twoColumnDetail('Fixes applied', (string) $applied);
            $this->components->twoColumnDetail('Fixes skipped', (string) $skipped);
        }

        if ($errors > 0) {
            $this->components->twoColumnDetail('<fg=red>Errors</>', (string) $errors);
        }

        $this->components->twoColumnDetail('Files affected', (string) $allModifiedFiles->count());

        if ($dryRun) {
            $this->newLine();
            $this->line('  Run without <fg=cyan>--dry-run</> to apply these fixes.');
        }

        if (! $dryRun && $applied > 0) {
            $this->newLine();
            $this->components->warn('Remember to review the changes and run your test suite.');
        }
    }
}
