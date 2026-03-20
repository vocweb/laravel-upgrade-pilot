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

        $composerJson[$section][$package] = $constraint;

        file_put_contents(
            $composerPath,
            json_encode($composerJson, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n",
        );

        return new FixResult(
            changeId: $changeId,
            fixerType: 'composer_update',
            applied: true,
            description: "Updated \"{$package}\" from \"{$currentConstraint}\" to \"{$constraint}\" in {$section}.",
            filesModified: ['composer.json'],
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
