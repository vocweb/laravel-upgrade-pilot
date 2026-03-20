<?php

declare(strict_types=1);

namespace vocweb\UpgradePilot\Fixer;

interface FixerInterface
{
    /**
     * Check if this fixer supports the given auto_fix configuration.
     */
    public function supports(array $autoFix): bool;

    /**
     * Preview the fix without applying (dry-run).
     */
    public function preview(array $change, string $basePath): FixResult;

    /**
     * Apply the fix to the codebase.
     */
    public function apply(array $change, string $basePath): FixResult;
}
