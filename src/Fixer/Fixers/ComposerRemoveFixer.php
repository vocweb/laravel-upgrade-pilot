<?php

declare(strict_types=1);

namespace vocweb\UpgradePilot\Fixer\Fixers;

use vocweb\UpgradePilot\Fixer\FixerInterface;
use vocweb\UpgradePilot\Fixer\FixResult;

class ComposerRemoveFixer implements FixerInterface
{
    public function supports(array $autoFix): bool
    {
        return ($autoFix['type'] ?? '') === 'composer_remove';
    }

    public function preview(array $change, string $basePath): FixResult
    {
        $autoFix = $change['auto_fix'];
        $changeId = $change['id'] ?? 'unknown';
        $package = $autoFix['package'] ?? '';

        if ($package === '') {
            return new FixResult(
                changeId: $changeId,
                fixerType: 'composer_remove',
                applied: false,
                description: 'Missing package in auto_fix configuration.',
                error: 'Invalid auto_fix configuration: package is required.',
            );
        }

        $composerPath = $basePath . '/composer.json';

        if (! file_exists($composerPath)) {
            return new FixResult(
                changeId: $changeId,
                fixerType: 'composer_remove',
                applied: false,
                description: 'composer.json not found.',
                error: 'File not found: composer.json',
            );
        }

        $composerJson = json_decode(file_get_contents($composerPath), true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            return new FixResult(
                changeId: $changeId,
                fixerType: 'composer_remove',
                applied: false,
                description: 'Failed to parse composer.json.',
                error: 'Invalid JSON in composer.json: ' . json_last_error_msg(),
            );
        }

        $section = $this->findPackageSection($composerJson, $package);

        if ($section === null) {
            return new FixResult(
                changeId: $changeId,
                fixerType: 'composer_remove',
                applied: false,
                description: "Package \"{$package}\" not found in composer.json.",
            );
        }

        $currentConstraint = $composerJson[$section][$package];
        $diff = $this->generateDiff($package, $currentConstraint, $section);

        return new FixResult(
            changeId: $changeId,
            fixerType: 'composer_remove',
            applied: false,
            description: "Would remove \"{$package}\" (\"{$currentConstraint}\") from {$section}.",
            filesModified: ['composer.json'],
            diff: $diff,
        );
    }

    public function apply(array $change, string $basePath): FixResult
    {
        $autoFix = $change['auto_fix'];
        $changeId = $change['id'] ?? 'unknown';
        $package = $autoFix['package'] ?? '';

        if ($package === '') {
            return new FixResult(
                changeId: $changeId,
                fixerType: 'composer_remove',
                applied: false,
                description: 'Missing package in auto_fix configuration.',
                error: 'Invalid auto_fix configuration: package is required.',
            );
        }

        $composerPath = $basePath . '/composer.json';

        if (! file_exists($composerPath)) {
            return new FixResult(
                changeId: $changeId,
                fixerType: 'composer_remove',
                applied: false,
                description: 'composer.json not found.',
                error: 'File not found: composer.json',
            );
        }

        $composerJson = json_decode(file_get_contents($composerPath), true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            return new FixResult(
                changeId: $changeId,
                fixerType: 'composer_remove',
                applied: false,
                description: 'Failed to parse composer.json.',
                error: 'Invalid JSON in composer.json: ' . json_last_error_msg(),
            );
        }

        $section = $this->findPackageSection($composerJson, $package);

        if ($section === null) {
            return new FixResult(
                changeId: $changeId,
                fixerType: 'composer_remove',
                applied: false,
                description: "Package \"{$package}\" not found in composer.json.",
            );
        }

        $currentConstraint = $composerJson[$section][$package];
        $diff = $this->generateDiff($package, $currentConstraint, $section);

        // Run composer remove to properly uninstall the package
        $isDevSection = $section === 'require-dev';
        $devFlag = $isDevSection ? '--dev ' : '';
        $packageArg = escapeshellarg($package);
        $command = "cd " . escapeshellarg($basePath) . " && composer remove {$devFlag}{$packageArg} --no-interaction";

        // Use passthru for real-time output so user sees composer progress
        echo "\n  Running: composer remove {$package}\n\n";
        $exitCode = 0;
        passthru($command, $exitCode);
        echo "\n";

        if ($exitCode !== 0) {
            return new FixResult(
                changeId: $changeId,
                fixerType: 'composer_remove',
                applied: false,
                description: "Failed: composer remove {$package}",
                filesModified: [],
                diff: $diff,
                error: "composer remove exited with code {$exitCode}",
            );
        }

        return new FixResult(
            changeId: $changeId,
            fixerType: 'composer_remove',
            applied: true,
            description: "Ran: composer remove {$package} (was {$currentConstraint} in {$section})",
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
     * Generate a unified diff showing the package removal.
     */
    protected function generateDiff(string $package, string $constraint, string $section): string
    {
        $removedLine = "        \"{$package}\": \"{$constraint}\"";

        return implode("\n", [
            '--- a/composer.json',
            '+++ b/composer.json',
            "@@ {$section} @@",
            "-{$removedLine}",
        ]);
    }
}
