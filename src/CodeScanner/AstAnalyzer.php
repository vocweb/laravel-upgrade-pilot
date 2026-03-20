<?php

declare(strict_types=1);

namespace vocweb\UpgradePilot\CodeScanner;

use vocweb\UpgradePilot\CodeScanner\Visitors\DeprecatedMethodVisitor;
use vocweb\UpgradePilot\CodeScanner\Visitors\RemovedClassVisitor;
use vocweb\UpgradePilot\CodeScanner\Visitors\TraitUsageVisitor;
use vocweb\UpgradePilot\CodeScanner\Visitors\TypeChangeVisitor;

class AstAnalyzer
{
    protected AstPatternMatcher $matcher;

    public function __construct()
    {
        $this->matcher = new AstPatternMatcher();
    }

    /**
     * Scan a PHP file using AST analysis for a specific breaking change rule.
     *
     * @param array $change The breaking change rule (with detection config)
     * @param string $filePath Absolute path to the PHP file
     * @return array Matches found in this file
     */
    public function analyzeFile(array $change, string $filePath): array
    {
        // Only analyze PHP files
        if (pathinfo($filePath, PATHINFO_EXTENSION) !== 'php') {
            return [];
        }

        $code = file_get_contents($filePath);
        $visitors = $this->buildVisitors($change);

        if (empty($visitors)) {
            return [];
        }

        return $this->matcher->analyze($code, $visitors);
    }

    /**
     * Scan multiple files for a breaking change using AST.
     *
     * @param array $change The breaking change rule
     * @param array $files Array of absolute file paths
     * @param string $basePath Project base path for relative path calculation
     * @return array{files: array, count: int}
     */
    public function scan(array $change, array $files, string $basePath): array
    {
        $allMatches = [];
        $totalCount = 0;

        foreach ($files as $file) {
            $matches = $this->analyzeFile($change, $file);

            if (!empty($matches)) {
                $relativePath = ltrim(str_replace($basePath, '', $file), '/');
                $fileMatches = [];

                foreach ($matches as $match) {
                    $fileMatches[] = [
                        'line' => $match['line'],
                        'pattern' => $match['type'] . ': ' . ($match['method'] ?? $match['class'] ?? $match['trait'] ?? ''),
                        'match' => $match['method'] ?? $match['class'] ?? $match['trait'] ?? '',
                    ];
                }

                $allMatches[] = [
                    'file' => $relativePath,
                    'matches' => $fileMatches,
                ];
                $totalCount += count($fileMatches);
            }
        }

        return ['files' => $allMatches, 'count' => $totalCount];
    }

    /**
     * Build appropriate visitors based on the change's detection configuration.
     *
     * @return array<int, DeprecatedMethodVisitor|RemovedClassVisitor|TraitUsageVisitor|TypeChangeVisitor>
     */
    protected function buildVisitors(array $change): array
    {
        $detection = $change['detection'] ?? [];
        $visitors = [];

        // Check for AST-specific detection hints
        $astConfig = $detection['ast'] ?? [];

        if (!empty($astConfig['deprecated_methods'])) {
            $visitors[] = new DeprecatedMethodVisitor($astConfig['deprecated_methods']);
        }

        if (!empty($astConfig['removed_classes'])) {
            $visitors[] = new RemovedClassVisitor($astConfig['removed_classes']);
        }

        if (!empty($astConfig['trait_changes'])) {
            $visitors[] = new TraitUsageVisitor($astConfig['trait_changes']);
        }

        if (!empty($astConfig['type_changes'])) {
            $visitors[] = new TypeChangeVisitor($astConfig['type_changes']);
        }

        // If no AST-specific config, try to infer from the detection pattern
        if (empty($visitors) && !empty($detection['pattern'])) {
            $pattern = $detection['pattern'];

            // If pattern looks like a method call, create a deprecated method visitor
            if (preg_match('/(\w+)\s*\(/', $pattern, $m)) {
                $visitors[] = new DeprecatedMethodVisitor([
                    ['method' => $m[1], 'class' => null, 'replacement' => null],
                ]);
            }

            // If pattern looks like a class/trait usage
            if (preg_match('/use\s+(\w+);/', $pattern, $m)) {
                $visitors[] = new TraitUsageVisitor([
                    ['trait' => $m[1], 'fqcn' => null, 'message' => $change['title'] ?? ''],
                ]);
            }
        }

        return $visitors;
    }
}
