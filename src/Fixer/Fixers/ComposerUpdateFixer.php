<?php

declare(strict_types=1);

namespace vocweb\UpgradePilot\Fixer\Fixers;

use vocweb\UpgradePilot\Fixer\FixerInterface;
use vocweb\UpgradePilot\Fixer\FixResult;

class ComposerUpdateFixer implements FixerInterface
{
    public function supports(array $autoFix): bool
    {
        return ($autoFix['type'] ?? '') === 'composer_update';
    }

    public function preview(array $change, string $basePath): FixResult
    {
        $autoFix = $change['auto_fix'];
        $changeId = $change['id'] ?? 'unknown';
        $package = $autoFix['package'] ?? '';
        $constraint = $autoFix['constraint'] ?? '';

        if ($package === '' || $constraint === '') {
            return new FixResult(
                changeId: $changeId,
                fixerType: 'composer_update',
                applied: false,
                description: 'Missing package or constraint in auto_fix configuration.',
                error: 'Invalid auto_fix configuration: package and constraint are required.',
            );
        }

        $composerPath = $basePath . '/composer.json';

        if (! file_exists($composerPath)) {
            return new FixResult(
                changeId: $changeId,
                fixerType: 'composer_update',
                applied: false,
                description: 'composer.json not found.',
                error: 'File not found: composer.json',
            );
        }

        $composerJson = json_decode(file_get_contents($composerPath), true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            return new FixResult(
                changeId: $changeId,
                fixerType: 'composer_update',
                applied: false,
                description: 'Failed to parse composer.json.',
                error: 'Invalid JSON in composer.json: ' . json_last_error_msg(),
            );
        }

        $section = $this->findPackageSection($composerJson, $package);

        if ($section === null) {
            return new FixResult(
                changeId: $changeId,
                fixerType: 'composer_update',
                applied: false,
                description: "Package \"{$package}\" not found in composer.json.",
            );
        }

        $currentConstraint = $composerJson[$section][$package];
        $diff = $this->generateDiff($composerPath, $package, $currentConstraint, $constraint, $section);

        return new FixResult(
            changeId: $changeId,
            fixerType: 'composer_update',
            applied: false,
            description: "Would update \"{$package}\" from \"{$currentConstraint}\" to \"{$constraint}\" in {$section}.",
            filesModified: ['composer.json'],
            diff: $diff,
        );
    }

    public function apply(array $change, string $basePath): FixResult
    {
        $autoFix = $change['auto_fix'];
        $changeId = $change['id'] ?? 'unknown';
        $package = $autoFix['package'] ?? '';
        $constraint = $autoFix['constraint'] ?? '';

        if ($package === '' || $constraint === '') {
            return new FixResult(
                changeId: $changeId,
                fixerType: 'composer_update',
                applied: false,
                description: 'Missing package or constraint in auto_fix configuration.',
                error: 'Invalid auto_fix configuration: package and constraint are required.',
            );
        }

        $composerPath = $basePath . '/composer.json';

        if (! file_exists($composerPath)) {
            return new FixResult(
                changeId: $changeId,
                fixerType: 'composer_update',
                applied: false,
                description: 'composer.json not found.',
                error: 'File not found: composer.json',
            );
        }

        $composerJson = json_decode(file_get_contents($composerPath), true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            return new FixResult(
                changeId: $changeId,
                fixerType: 'composer_update',
                applied: false,
                description: 'Failed to parse composer.json.',
                error: 'Invalid JSON in composer.json: ' . json_last_error_msg(),
            );
        }

        $section = $this->findPackageSection($composerJson, $package);
        $currentConstraint = $section !== null ? ($composerJson[$section][$package] ?? '') : '';
        $diff = $currentConstraint !== ''
            ? $this->generateDiff($composerPath, $package, $currentConstraint, $constraint, $section ?? 'require')
            : '';

        // Run composer require to properly update the package
        $isDevSection = $section === 'require-dev';
        $devFlag = $isDevSection ? '--dev ' : '';
        $packageArg = escapeshellarg("{$package}:{$constraint}");
        $command = "cd " . escapeshellarg($basePath) . " && composer require {$devFlag}{$packageArg} --no-interaction --with-all-dependencies";

        // Use passthru for real-time output so user sees composer progress
        echo "\n  Running: composer require {$package}:{$constraint}\n\n";
        $exitCode = 0;
        passthru($command, $exitCode);
        echo "\n";

        if ($exitCode !== 0) {
            return new FixResult(
                changeId: $changeId,
                fixerType: 'composer_update',
                applied: false,
                description: "Failed: composer require {$package}:{$constraint}",
                filesModified: [],
                diff: $diff,
                error: "composer require exited with code {$exitCode}",
            );
        }

        return new FixResult(
            changeId: $changeId,
            fixerType: 'composer_update',
            applied: true,
            description: "Ran: composer require {$package}:{$constraint}" . ($currentConstraint !== '' ? " (was {$currentConstraint})" : ''),
            filesModified: ['composer.json', 'composer.lock'],
            diff: $diff,
        );
    }

    /**
     * Find which section (require or require-dev) contains the package.
     */
    protected function findPackageSection(array $composerJson, string $package): ?string
    {
        if (isset($composerJson['require'][$package])) {
            return 'require';
        }

        if (isset($composerJson['require-dev'][$package])) {
            return 'require-dev';
        }

        return null;
    }

    /**
     * Generate a unified diff showing the composer.json constraint change.
     */
    protected function generateDiff(
        string $composerPath,
        string $package,
        string $oldConstraint,
        string $newConstraint,
        string $section,
    ): string {
        $oldLine = "        \"{$package}\": \"{$oldConstraint}\"";
        $newLine = "        \"{$package}\": \"{$newConstraint}\"";

        return implode("\n", [
            '--- a/composer.json',
            '+++ b/composer.json',
            "@@ {$section} @@",
            "-{$oldLine}",
            "+{$newLine}",
        ]);
    }
}
