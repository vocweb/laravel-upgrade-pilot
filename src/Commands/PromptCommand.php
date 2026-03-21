<?php

declare(strict_types=1);

namespace vocweb\UpgradePilot\Commands;

use Illuminate\Console\Command;
use vocweb\UpgradePilot\Analysis\AnalysisResult;
use vocweb\UpgradePilot\Analysis\ProjectAnalyzer;
use vocweb\UpgradePilot\Commands\Concerns\OutputCompatibility;

class PromptCommand extends Command
{
    use OutputCompatibility;

    protected $signature = 'upgrade:prompt
        {--target= : Target Laravel major version}
        {--output= : Save prompt to file instead of stdout}
        {--path= : Custom project path}';

    protected $description = 'Generate an AI-ready upgrade prompt based on project analysis';

    public function handle(ProjectAnalyzer $analyzer): int
    {
        $target = $this->option('target') ? (int) $this->option('target') : null;
        $basePath = $this->option('path') ?: null;
        $outputFile = $this->option('output') ? (string) $this->option('output') : null;

        try {
            $result = $analyzer->analyze($target, $basePath);
        } catch (\RuntimeException $e) {
            $this->outputError($e->getMessage());

            return self::FAILURE;
        }

        $prompt = $this->generatePrompt($result);

        if ($outputFile !== null) {
            file_put_contents($outputFile, $prompt);
            $this->outputInfo("Prompt saved to: {$outputFile}");

            return self::SUCCESS;
        }

        // Output raw prompt to stdout (pipeable)
        $this->line($prompt);

        return self::SUCCESS;
    }

    protected function generatePrompt(AnalysisResult $result): string
    {
        $sections = [];

        $sections[] = $this->sectionHeader($result);
        $sections[] = $this->sectionComposerDependencies($result);
        $sections[] = $this->sectionBreakingChanges($result);
        $sections[] = $this->sectionPackageCompatibility($result);
        $sections[] = $this->sectionManualReview($result);
        $sections[] = $this->sectionVerification($result);

        return implode("\n", array_filter($sections));
    }

    protected function sectionHeader(AnalysisResult $result): string
    {
        $lines = [];
        $lines[] = '# Laravel Upgrade Task';
        $lines[] = '';
        $lines[] = '## Context';
        $lines[] = "- **Current**: Laravel {$result->currentVersion} (PHP {$result->phpVersion})";
        $lines[] = "- **Target**: Laravel {$result->targetMajor}.x (requires PHP {$result->requiredPhpVersion}+)";
        $lines[] = "- **Risk Score**: {$result->riskScore}/10 (" . strtoupper($result->riskLevel) . ')';
        $lines[] = "- **Estimated Effort**: {$result->estimatedEffort}";
        $lines[] = "- **Auto-fixable**: {$result->autoFixablePercent}%";

        if (! $result->phpCompatible) {
            $lines[] = '';
            $lines[] = "> **WARNING**: Current PHP {$result->phpVersion} is NOT compatible with Laravel {$result->targetMajor}.x. Upgrade PHP to {$result->requiredPhpVersion}+ first.";
        }

        if (! empty($result->missingExtensions)) {
            $lines[] = '';
            $lines[] = '> **Missing PHP extensions**: ' . implode(', ', $result->missingExtensions);
        }

        $lines[] = '';

        return implode("\n", $lines);
    }

    protected function sectionComposerDependencies(AnalysisResult $result): string
    {
        $composerChanges = $result->breakingChanges->filter(function ($change) {
            $type = $change['auto_fix']['type'] ?? '';

            return in_array($type, ['composer_update', 'composer_remove']);
        });

        if ($composerChanges->isEmpty()) {
            return '';
        }

        $lines = [];
        $lines[] = '## Step 1: Update Composer Dependencies';
        $lines[] = '';
        $lines[] = 'Run these commands in order:';
        $lines[] = '';
        $lines[] = '```bash';

        foreach ($composerChanges as $change) {
            $autoFix = $change['auto_fix'];

            if ($autoFix['type'] === 'composer_update') {
                $lines[] = "composer require {$autoFix['package']}:{$autoFix['constraint']}";
            } elseif ($autoFix['type'] === 'composer_remove') {
                $lines[] = "composer remove {$autoFix['package']}";
            }
        }

        $lines[] = '```';
        $lines[] = '';

        return implode("\n", $lines);
    }

    protected function sectionBreakingChanges(AnalysisResult $result): string
    {
        $codeChanges = $result->breakingChanges->filter(function ($change) {
            $type = $change['auto_fix']['type'] ?? '';

            return $type === 'code_replace' || $type === 'ast_replace';
        });

        $detectedChanges = $result->breakingChanges->filter(function ($change) {
            $hasAutoFix = ! empty($change['auto_fix']);
            $isComposer = in_array($change['auto_fix']['type'] ?? '', ['composer_update', 'composer_remove']);

            return ! $hasAutoFix && ($change['match_count'] ?? 0) > 0;
        });

        $allChanges = $codeChanges->merge($detectedChanges);

        if ($allChanges->isEmpty()) {
            return '';
        }

        $stepNumber = $result->breakingChanges->contains(fn ($c) => in_array($c['auto_fix']['type'] ?? '', ['composer_update', 'composer_remove'])) ? 2 : 1;

        $lines = [];
        $lines[] = "## Step {$stepNumber}: Fix Breaking Changes";
        $lines[] = '';

        foreach ($allChanges as $change) {
            $severity = strtoupper($change['severity'] ?? 'medium');
            $title = $change['title'] ?? $change['id'];
            $matchCount = $change['match_count'] ?? 0;

            $lines[] = "### [{$severity}] {$title}" . ($matchCount > 0 ? " ({$matchCount} occurrences)" : '');
            $lines[] = '';

            if (! empty($change['description'])) {
                $lines[] = $change['description'];
                $lines[] = '';
            }

            // Show affected files with line numbers
            $matchedFiles = $change['matched_files'] ?? [];
            if (! empty($matchedFiles)) {
                $lines[] = '**Files affected:**';
                foreach (array_slice($matchedFiles, 0, 20) as $fileEntry) {
                    $file = $fileEntry['file'] ?? '';
                    $matches = $fileEntry['matches'] ?? [];
                    if (! empty($matches)) {
                        $lineNums = array_map(fn ($m) => $m['line'] ?? '?', $matches);
                        $lines[] = "- `{$file}`:" . implode(',', array_slice($lineNums, 0, 5));
                    } else {
                        $lines[] = "- `{$file}`";
                    }
                }
                if (count($matchedFiles) > 20) {
                    $lines[] = '- ...and ' . (count($matchedFiles) - 20) . ' more files';
                }
                $lines[] = '';
            }

            // Show search/replace pattern if available
            $autoFix = $change['auto_fix'] ?? [];
            if (! empty($autoFix['search']) && ! empty($autoFix['replace'])) {
                $lines[] = '**Find and replace:**';
                $lines[] = "- Search: `{$autoFix['search']}`";
                $lines[] = "- Replace: `{$autoFix['replace']}`";
                $lines[] = '';
            }

            // Show manual steps
            $manualSteps = $change['manual_steps'] ?? [];
            if (! empty($manualSteps)) {
                $lines[] = '**Steps:**';
                foreach ($manualSteps as $step) {
                    $lines[] = "- {$step}";
                }
                $lines[] = '';
            }

            if (! empty($change['docs_url'])) {
                $lines[] = "Docs: {$change['docs_url']}";
                $lines[] = '';
            }
        }

        return implode("\n", $lines);
    }

    protected function sectionPackageCompatibility(AnalysisResult $result): string
    {
        $issues = $result->packageIssues->filter(fn ($p) => $p['status'] !== 'compatible');

        if ($issues->isEmpty()) {
            return '';
        }

        $lines = [];
        $lines[] = '## Package Compatibility Issues';
        $lines[] = '';

        foreach ($issues as $pkg) {
            $status = strtoupper($pkg['status']);
            $lines[] = "- **[{$status}]** `{$pkg['name']}` (current: {$pkg['current_version']}): {$pkg['message']}";

            if (! empty($pkg['latest_version'])) {
                $lines[] = "  - Latest: {$pkg['latest_version']}";
            }

            if (! empty($pkg['replacement'])) {
                $lines[] = "  - Suggested replacement: `{$pkg['replacement']}`";
            }
        }

        $lines[] = '';

        return implode("\n", $lines);
    }

    protected function sectionManualReview(AnalysisResult $result): string
    {
        $manualChanges = $result->breakingChanges->filter(function ($change) {
            $hasAutoFix = ! empty($change['auto_fix']);
            $matchCount = $change['match_count'] ?? 0;

            return ! $hasAutoFix && $matchCount === 0 && ! empty($change['manual_steps']);
        });

        // Include advisory items
        $advisories = $result->breakingChanges->filter(function ($change) {
            return ($change['detection_type'] ?? '') === 'advisory';
        });

        $all = $manualChanges->merge($advisories)->unique('id');

        if ($all->isEmpty()) {
            return '';
        }

        $lines = [];
        $lines[] = '## Manual Review Required';
        $lines[] = '';

        foreach ($all as $change) {
            $severity = strtoupper($change['severity'] ?? 'low');
            $title = $change['title'] ?? $change['id'];
            $lines[] = "### [{$severity}] {$title}";
            $lines[] = '';

            if (! empty($change['description'])) {
                $lines[] = $change['description'];
                $lines[] = '';
            }

            $manualSteps = $change['manual_steps'] ?? [];
            if (! empty($manualSteps)) {
                foreach ($manualSteps as $step) {
                    $lines[] = "- {$step}";
                }
                $lines[] = '';
            }

            if (! empty($change['docs_url'])) {
                $lines[] = "Docs: {$change['docs_url']}";
                $lines[] = '';
            }
        }

        return implode("\n", $lines);
    }

    protected function sectionVerification(AnalysisResult $result): string
    {
        $lines = [];
        $lines[] = '## Verification';
        $lines[] = '';
        $lines[] = 'After completing all changes:';
        $lines[] = '';
        $lines[] = '1. Run `composer update` to resolve all dependencies';
        $lines[] = '2. Run `php artisan optimize:clear` to clear caches';
        $lines[] = '3. Run `php artisan test` to verify all tests pass';
        $lines[] = '4. Check for deprecation warnings in test output';
        $lines[] = '5. Test critical application flows manually';
        $lines[] = '';

        return implode("\n", $lines);
    }
}
