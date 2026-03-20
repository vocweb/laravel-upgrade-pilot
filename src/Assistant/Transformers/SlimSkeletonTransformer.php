<?php

declare(strict_types=1);

namespace vocweb\UpgradePilot\Assistant\Transformers;

use vocweb\UpgradePilot\Assistant\Contracts\TransformerInterface;
use vocweb\UpgradePilot\Assistant\DTOs\RollbackData;
use vocweb\UpgradePilot\Assistant\DTOs\StepCategory;
use vocweb\UpgradePilot\Assistant\DTOs\StepResult;
use vocweb\UpgradePilot\Assistant\DTOs\VerificationResult;

final class SlimSkeletonTransformer implements TransformerInterface
{
    /**
     * Stock middleware files shipped in L10 that are built into L11's framework.
     * Key: relative path, Value: expected parent class (used to detect stock files).
     *
     * @var array<string, string>
     */
    private const STOCK_MIDDLEWARE = [
        'app/Http/Middleware/Authenticate.php' => 'Illuminate\\Auth\\Middleware\\Authenticate',
        'app/Http/Middleware/EncryptCookies.php' => 'Illuminate\\Cookie\\Middleware\\EncryptCookies',
        'app/Http/Middleware/PreventRequestsDuringMaintenance.php' => 'Illuminate\\Foundation\\Http\\Middleware\\PreventRequestsDuringMaintenance',
        'app/Http/Middleware/RedirectIfAuthenticated.php' => 'RedirectIfAuthenticated',
        'app/Http/Middleware/TrimStrings.php' => 'Illuminate\\Foundation\\Http\\Middleware\\TrimStrings',
        'app/Http/Middleware/ValidateSignature.php' => 'Illuminate\\Routing\\Middleware\\ValidateSignature',
        'app/Http/Middleware/VerifyCsrfToken.php' => 'Illuminate\\Foundation\\Http\\Middleware\\VerifyCsrfToken',
    ];

    /**
     * Maximum number of non-comment, non-blank lines in a method body
     * for it to be considered "stock" (minimal customization).
     */
    private const MAX_STOCK_BODY_LINES = 5;

    public function id(): string
    {
        return 'slim-skeleton-cleanup';
    }

    public function description(): string
    {
        return 'Remove stock Laravel 10 middleware files that are built into Laravel 11';
    }

    public function upgradeStep(): string
    {
        return '10-to-11';
    }

    public function applicable(string $basePath): bool
    {
        // Always applicable — checks internally which files to remove
        return true;
    }

    public function execute(string $basePath): StepResult
    {
        try {
            $removed = [];
            $kept = [];
            $warnings = [];

            foreach (self::STOCK_MIDDLEWARE as $relativePath => $parentClass) {
                $fullPath = $basePath . '/' . $relativePath;

                if (! file_exists($fullPath)) {
                    continue;
                }

                $content = (string) file_get_contents($fullPath);

                if ($this->isStockMiddleware($content, $parentClass)) {
                    unlink($fullPath);
                    $removed[] = $relativePath;
                } else {
                    $kept[] = $relativePath;
                    $warnings[] = "{$relativePath} has custom logic and was kept";
                }
            }

            if (empty($removed) && empty($kept)) {
                return new StepResult(
                    stepId: $this->id(),
                    category: StepCategory::Transformation,
                    success: true,
                    description: 'No stock middleware files found to remove',
                    rollbackData: new RollbackData('none'),
                    filesModified: [],
                    diff: 'No changes needed — no stock middleware files found.',
                );
            }

            $diff = $this->generateDiff($removed, $kept);

            return new StepResult(
                stepId: $this->id(),
                category: StepCategory::Transformation,
                success: true,
                description: sprintf(
                    'Removed %d stock middleware file(s), kept %d customized file(s)',
                    count($removed),
                    count($kept),
                ),
                rollbackData: new RollbackData('file_backup'),
                filesModified: $removed,
                diff: $diff,
            );
        } catch (\Throwable $e) {
            return $this->failResult($e->getMessage());
        }
    }

    public function verify(string $basePath): VerificationResult
    {
        $checks = [];
        $warnings = [];
        $passed = true;

        $stockRemaining = 0;

        foreach (self::STOCK_MIDDLEWARE as $relativePath => $parentClass) {
            $fullPath = $basePath . '/' . $relativePath;

            if (! file_exists($fullPath)) {
                continue;
            }

            $content = (string) file_get_contents($fullPath);

            if ($this->isStockMiddleware($content, $parentClass)) {
                $stockRemaining++;
                $warnings[] = "{$relativePath} is stock and should have been removed";
            }
        }

        if ($stockRemaining === 0) {
            $checks[] = 'No stock middleware files remaining';
        } else {
            $checks[] = "FAIL: {$stockRemaining} stock middleware file(s) still present";
            $passed = false;
        }

        return new VerificationResult(
            stepId: $this->id(),
            passed: $passed,
            checks: $checks,
            warnings: $warnings,
        );
    }

    public function rollback(string $basePath, RollbackData $data): bool
    {
        return false;
    }

    /**
     * Determine if a middleware file is "stock" (extends framework class with minimal customization).
     */
    private function isStockMiddleware(string $content, string $parentClass): bool
    {
        // Check if the file extends the expected parent class
        $shortParent = $this->getShortClassName($parentClass);

        // For RedirectIfAuthenticated, it doesn't extend a framework class in L10
        // but it's still stock if it only has the standard handle method
        if ($shortParent === 'RedirectIfAuthenticated') {
            return $this->isStockRedirectIfAuthenticated($content);
        }

        // Must extend the framework class
        if (! str_contains($content, 'extends Middleware') && ! str_contains($content, 'extends ' . $shortParent)) {
            return false;
        }

        // Count meaningful lines (non-blank, non-comment, non-bracket-only)
        $meaningfulLines = $this->countMeaningfulLines($content);

        // Stock files typically have very few meaningful lines beyond the class declaration
        return $meaningfulLines <= 15;
    }

    /**
     * Check if RedirectIfAuthenticated is stock (standard L10 implementation).
     */
    private function isStockRedirectIfAuthenticated(string $content): bool
    {
        // Stock version has a simple handle method that just checks Auth::guard
        if (! str_contains($content, 'function handle')) {
            return false;
        }

        // If it has more than one method, it's customized
        $methodCount = preg_match_all('/\bfunction\s+\w+\s*\(/', $content);

        return $methodCount <= 1;
    }

    /**
     * Count meaningful (non-boilerplate) lines in a file.
     */
    private function countMeaningfulLines(string $content): int
    {
        $lines = explode("\n", $content);
        $count = 0;

        foreach ($lines as $line) {
            $trimmed = trim($line);

            // Skip empty lines, comments, use statements, namespace, class declarations, brackets
            if ($trimmed === ''
                || str_starts_with($trimmed, '//')
                || str_starts_with($trimmed, '/*')
                || str_starts_with($trimmed, '*')
                || str_starts_with($trimmed, '<?php')
                || str_starts_with($trimmed, 'namespace ')
                || str_starts_with($trimmed, 'use ')
                || str_starts_with($trimmed, 'class ')
                || $trimmed === '{'
                || $trimmed === '}'
                || $trimmed === ');'
                || $trimmed === '];'
                || $trimmed === '['
                || $trimmed === ']'
            ) {
                continue;
            }

            $count++;
        }

        return $count;
    }

    private function getShortClassName(string $fqcn): string
    {
        $parts = explode('\\', $fqcn);

        return end($parts);
    }

    /**
     * @param array<string> $removed
     * @param array<string> $kept
     */
    private function generateDiff(array $removed, array $kept): string
    {
        $lines = [];
        $lines[] = '--- Stock middleware cleanup ---';
        $lines[] = '';

        foreach ($removed as $file) {
            $lines[] = '- Removed: ' . $file . ' (stock, built into L11)';
        }

        foreach ($kept as $file) {
            $lines[] = '! Kept: ' . $file . ' (has custom logic)';
        }

        return implode("\n", $lines);
    }

    private function failResult(string $error): StepResult
    {
        return new StepResult(
            stepId: $this->id(),
            category: StepCategory::Transformation,
            success: false,
            description: 'Failed to clean up stock middleware files',
            rollbackData: new RollbackData('none'),
            error: $error,
        );
    }
}
