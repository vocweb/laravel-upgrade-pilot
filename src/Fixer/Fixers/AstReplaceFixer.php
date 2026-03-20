<?php

declare(strict_types=1);

namespace vocweb\UpgradePilot\Fixer\Fixers;

use PhpParser\ParserFactory;
use PhpParser\PrettyPrinter\Standard;
use vocweb\UpgradePilot\Fixer\FixerInterface;
use vocweb\UpgradePilot\Fixer\FixResult;

class AstReplaceFixer implements FixerInterface
{
    protected CodeReplaceFixer $fallback;

    public function __construct()
    {
        $this->fallback = new CodeReplaceFixer();
    }

    public function supports(array $autoFix): bool
    {
        return ($autoFix['type'] ?? '') === 'ast_replace';
    }

    public function preview(array $change, string $basePath): FixResult
    {
        if (! $this->canUseAst($change)) {
            return $this->delegateToFallback($change, $basePath, applied: false);
        }

        return $this->previewWithAst($change, $basePath);
    }

    public function apply(array $change, string $basePath): FixResult
    {
        if (! $this->canUseAst($change)) {
            return $this->delegateToFallback($change, $basePath, applied: true);
        }

        return $this->applyWithAst($change, $basePath);
    }

    /**
     * Determine whether AST-based transformation is available for this change.
     *
     * Currently returns false, falling back to string-based replacement.
     * Can be enhanced to return true when AST node visitors are implemented
     * for specific transformation types.
     */
    protected function canUseAst(array $change): bool
    {
        // AST transformation support will be added incrementally.
        // For now, all ast_replace rules fall back to string-based replacement.
        return false;
    }

    /**
     * Delegate to CodeReplaceFixer as a fallback strategy.
     */
    protected function delegateToFallback(array $change, string $basePath, bool $applied): FixResult
    {
        $result = $applied
            ? $this->fallback->apply($change, $basePath)
            : $this->fallback->preview($change, $basePath);

        // Re-wrap with ast_replace fixer type for consistent reporting
        return new FixResult(
            changeId: $result->changeId,
            fixerType: 'ast_replace',
            applied: $result->applied,
            description: $result->description,
            filesModified: $result->filesModified,
            diff: $result->diff,
            error: $result->error,
        );
    }

    /**
     * Preview AST-based transformation (future implementation).
     *
     * This method parses PHP files using nikic/php-parser, applies node visitors
     * to transform the AST, and generates a diff from the pretty-printed output.
     */
    protected function previewWithAst(array $change, string $basePath): FixResult
    {
        $changeId = $change['id'] ?? 'unknown';
        $matchedFiles = $change['matched_files'] ?? [];
        $diffParts = [];
        $affectedFiles = [];

        $parser = (new ParserFactory())->createForNewestSupportedVersion();
        $printer = new Standard(['shortArraySyntax' => true]);

        foreach ($matchedFiles as $fileEntry) {
            $relativePath = $fileEntry['file'];
            $absolutePath = $basePath . '/' . $relativePath;

            if (! file_exists($absolutePath)) {
                continue;
            }

            $code = file_get_contents($absolutePath);

            try {
                $stmts = $parser->parse($code);

                if ($stmts === null) {
                    continue;
                }

                // Future: apply NodeTraverser with custom visitors here
                $newCode = $printer->prettyPrintFile($stmts);

                if ($newCode !== $code) {
                    $diffParts[] = $this->generateSimpleDiff($relativePath, $code, $newCode);
                    $affectedFiles[] = $relativePath;
                }
            } catch (\PhpParser\Error) {
                // Skip files that cannot be parsed
                continue;
            }
        }

        return new FixResult(
            changeId: $changeId,
            fixerType: 'ast_replace',
            applied: false,
            description: empty($affectedFiles)
                ? 'No AST transformations applicable.'
                : sprintf('Would transform %d file(s) via AST.', count($affectedFiles)),
            filesModified: $affectedFiles,
            diff: empty($diffParts) ? null : implode("\n", $diffParts),
        );
    }

    /**
     * Apply AST-based transformation (future implementation).
     */
    protected function applyWithAst(array $change, string $basePath): FixResult
    {
        $changeId = $change['id'] ?? 'unknown';
        $matchedFiles = $change['matched_files'] ?? [];
        $modifiedFiles = [];
        $diffParts = [];

        $parser = (new ParserFactory())->createForNewestSupportedVersion();
        $printer = new Standard(['shortArraySyntax' => true]);

        foreach ($matchedFiles as $fileEntry) {
            $relativePath = $fileEntry['file'];
            $absolutePath = $basePath . '/' . $relativePath;

            if (! file_exists($absolutePath)) {
                continue;
            }

            $code = file_get_contents($absolutePath);

            try {
                $stmts = $parser->parse($code);

                if ($stmts === null) {
                    continue;
                }

                // Future: apply NodeTraverser with custom visitors here
                $newCode = $printer->prettyPrintFile($stmts);

                if ($newCode !== $code) {
                    $diffParts[] = $this->generateSimpleDiff($relativePath, $code, $newCode);
                    file_put_contents($absolutePath, $newCode);
                    $modifiedFiles[] = $relativePath;
                }
            } catch (\PhpParser\Error) {
                continue;
            }
        }

        return new FixResult(
            changeId: $changeId,
            fixerType: 'ast_replace',
            applied: ! empty($modifiedFiles),
            description: empty($modifiedFiles)
                ? 'No AST transformations applicable.'
                : sprintf('Transformed %d file(s) via AST.', count($modifiedFiles)),
            filesModified: $modifiedFiles,
            diff: empty($diffParts) ? null : implode("\n", $diffParts),
        );
    }

    /**
     * Generate a simple unified diff between old and new content.
     */
    protected function generateSimpleDiff(string $relativePath, string $oldContent, string $newContent): string
    {
        $oldLines = explode("\n", $oldContent);
        $newLines = explode("\n", $newContent);

        $output = [
            "--- a/{$relativePath}",
            "+++ b/{$relativePath}",
        ];

        $oldCount = count($oldLines);
        $newCount = count($newLines);

        // Simple line-by-line diff with context
        $contextSize = 3;
        $inChange = false;
        $hunkOldStart = 0;
        $hunkLines = [];

        for ($i = 0; $i < max($oldCount, $newCount); $i++) {
            $oldLine = $i < $oldCount ? $oldLines[$i] : null;
            $newLine = $i < $newCount ? $newLines[$i] : null;

            if ($oldLine === $newLine) {
                if ($inChange) {
                    $hunkLines[] = ' ' . ($oldLine ?? '');
                }

                continue;
            }

            if (! $inChange) {
                $inChange = true;
                $hunkOldStart = max(0, $i - $contextSize);

                // Add context before
                for ($ctx = $hunkOldStart; $ctx < $i; $ctx++) {
                    if ($ctx < $oldCount) {
                        $hunkLines[] = ' ' . $oldLines[$ctx];
                    }
                }
            }

            if ($oldLine !== null) {
                $hunkLines[] = '-' . $oldLine;
            }

            if ($newLine !== null) {
                $hunkLines[] = '+' . $newLine;
            }
        }

        if (! empty($hunkLines)) {
            $output[] = sprintf('@@ -%d,%d +%d,%d @@', $hunkOldStart + 1, $oldCount, $hunkOldStart + 1, $newCount);
            $output = array_merge($output, $hunkLines);
        }

        return implode("\n", $output);
    }
}
