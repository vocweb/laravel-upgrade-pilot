<?php

namespace vocweb\UpgradePilot\CodeScanner;

use Illuminate\Support\Collection;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

class CodeScanner
{
    protected array $scanDirs;

    protected array $excludePatterns;

    protected ?AstAnalyzer $astAnalyzer = null;

    public function __construct(?array $scanDirs = null, ?array $excludePatterns = null)
    {
        $this->scanDirs = $scanDirs ?? config('upgrade-pilot.scan_directories') ?? ['app', 'config', 'database', 'routes', 'resources/views', 'tests'];
        $this->excludePatterns = $excludePatterns ?? config('upgrade-pilot.exclude_patterns') ?? ['vendor/*', 'node_modules/*', 'storage/*', '.git/*'];
        $this->astAnalyzer = new AstAnalyzer();
    }

    /**
     * Scan codebase for patterns defined in breaking changes.
     *
     * @param  Collection  $breakingChanges  Breaking changes with detection rules
     * @return Collection Matched issues with file locations
     */
    public function scan(Collection $breakingChanges, ?string $basePath = null): Collection
    {
        $basePath ??= base_path();
        $matches = collect();

        foreach ($breakingChanges as $change) {
            $detection = $change['detection'] ?? null;
            if (! $detection) {
                // No detection rule → include as advisory
                $matches->push(array_merge($change, [
                    'matched_files' => [],
                    'match_count' => 0,
                    'detection_type' => 'advisory',
                ]));

                continue;
            }

            $type = $detection['type'] ?? 'code_pattern';

            $matched = match ($type) {
                'code_pattern' => $this->scanForCodePattern($change, $detection, $basePath),
                'file_exists' => $this->checkFileExists($detection, $basePath),
                'composer' => $this->checkComposer($detection, $basePath),
                'config_value' => $this->checkConfigValue($detection, $basePath),
                default => ['files' => [], 'count' => 0],
            };

            $matches->push(array_merge($change, [
                'matched_files' => $matched['files'],
                'match_count' => $matched['count'],
                'detection_type' => $type,
            ]));
        }

        // Keep changes that have matches, are advisory, or have manual steps
        return $matches->filter(function ($m) {
            return $m['match_count'] > 0
                || $m['detection_type'] === 'advisory'
                || ! empty($m['manual_steps']);
        })->values();
    }

    /**
     * Scan for code patterns using AST first, falling back to regex.
     */
    protected function scanForCodePattern(array $change, array $detection, string $basePath): array
    {
        // Try AST analysis first for PHP files (more accurate, no false positives on comments/strings)
        if ($this->astAnalyzer && $this->hasAstConfig($change)) {
            $files = $this->getFiles($basePath, $detection['files_pattern'] ?? '**/*.php');
            $astResult = $this->astAnalyzer->scan($change, $files, $basePath);

            if ($astResult['count'] > 0) {
                return $astResult;
            }
        }

        // Fallback to regex-based scanning
        return $this->scanForPattern($detection, $basePath);
    }

    /**
     * Check if a change has AST-specific configuration or is suitable for AST analysis.
     */
    protected function hasAstConfig(array $change): bool
    {
        return ! empty($change['detection']['ast']);
    }

    /**
     * Scan files for a code pattern (string/regex).
     */
    protected function scanForPattern(array $detection, string $basePath): array
    {
        $patterns = (array) ($detection['pattern'] ?? []);
        $searchPatterns = (array) ($detection['search_patterns'] ?? []);
        $allPatterns = array_merge($patterns, $searchPatterns);

        if (empty($allPatterns)) {
            return ['files' => [], 'count' => 0];
        }

        $filePattern = $detection['files_pattern'] ?? '**/*.php';
        $exclude = $detection['exclude'] ?? null;

        $files = $this->getFiles($basePath, $filePattern);
        $matches = [];
        $totalCount = 0;

        foreach ($files as $file) {
            $content = file_get_contents($file);
            $relativePath = $this->relativePath($file, $basePath);
            $fileMatches = [];

            foreach ($allPatterns as $pattern) {
                // Skip if exclude pattern matches
                if ($exclude && str_contains($content, $exclude)) {
                    continue;
                }

                if ($this->isRegex($pattern)) {
                    if (preg_match_all($pattern, $content, $m, PREG_OFFSET_CAPTURE)) {
                        foreach ($m[0] as $match) {
                            $line = substr_count(substr($content, 0, $match[1]), "\n") + 1;
                            $fileMatches[] = [
                                'line' => $line,
                                'pattern' => $pattern,
                                'match' => mb_substr($match[0], 0, 100),
                            ];
                        }
                    }
                } else {
                    $offset = 0;
                    while (($pos = strpos($content, $pattern, $offset)) !== false) {
                        $line = substr_count(substr($content, 0, $pos), "\n") + 1;
                        $fileMatches[] = [
                            'line' => $line,
                            'pattern' => $pattern,
                            'match' => $pattern,
                        ];
                        $offset = $pos + strlen($pattern);
                    }
                }
            }

            if (! empty($fileMatches)) {
                $matches[] = [
                    'file' => $relativePath,
                    'matches' => $fileMatches,
                ];
                $totalCount += count($fileMatches);
            }
        }

        return ['files' => $matches, 'count' => $totalCount];
    }

    /**
     * Check if a specific file exists.
     */
    protected function checkFileExists(array $detection, string $basePath): array
    {
        $path = $detection['path'] ?? '';
        $fullPath = $basePath . '/' . $path;

        $exists = file_exists($fullPath);
        $shouldExist = $detection['should_exist'] ?? true;

        if ($exists === $shouldExist) {
            return ['files' => [], 'count' => 0];
        }

        return [
            'files' => [['file' => $path, 'matches' => []]],
            'count' => 1,
        ];
    }

    /**
     * Check composer.json for specific dependency constraints.
     */
    protected function checkComposer(array $detection, string $basePath): array
    {
        $composerFile = $basePath . '/composer.json';
        if (! file_exists($composerFile)) {
            return ['files' => [], 'count' => 0];
        }

        $composer = json_decode(file_get_contents($composerFile), true);
        $package = $detection['package'] ?? null;
        $constraint = $detection['constraint'] ?? null;

        if (! $package) {
            return ['files' => [], 'count' => 0];
        }

        $allDeps = array_merge($composer['require'] ?? [], $composer['require-dev'] ?? []);

        if (! isset($allDeps[$package])) {
            return ['files' => [], 'count' => 0];
        }

        $currentConstraint = $allDeps[$package];

        // Simple check: if constraint rule says "<3.0" and current has "^2", it's a match
        if ($constraint && $this->constraintMatches($currentConstraint, $constraint)) {
            return [
                'files' => [[
                    'file' => 'composer.json',
                    'matches' => [[
                        'line' => 0,
                        'pattern' => "Package {$package}: {$currentConstraint}",
                        'match' => "Needs update from {$currentConstraint}",
                    ]],
                ]],
                'count' => 1,
            ];
        }

        return ['files' => [], 'count' => 0];
    }

    /**
     * Check a config value.
     */
    protected function checkConfigValue(array $detection, string $basePath): array
    {
        $file = $detection['file'] ?? '';
        $key = $detection['key'] ?? '';
        $fullPath = $basePath . '/' . $file;

        if (! file_exists($fullPath)) {
            return [
                'files' => [['file' => $file, 'matches' => [['line' => 0, 'pattern' => "Missing config file: {$file}", 'match' => '']]]],
                'count' => 1,
            ];
        }

        return ['files' => [], 'count' => 0];
    }

    /**
     * Get all PHP files in scan directories.
     *
     * @return array<string>
     */
    protected function getFiles(string $basePath, string $pattern): array
    {
        $files = [];

        foreach ($this->scanDirs as $dir) {
            $fullDir = $basePath . '/' . $dir;
            if (! is_dir($fullDir)) {
                continue;
            }

            $extension = pathinfo($pattern, PATHINFO_EXTENSION) ?: 'php';
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($fullDir, RecursiveDirectoryIterator::SKIP_DOTS)
            );

            foreach ($iterator as $file) {
                /** @var SplFileInfo $file */
                if ($file->isDir()) {
                    continue;
                }

                $path = $file->getPathname();

                if ($extension !== '*' && $file->getExtension() !== $extension) {
                    continue;
                }

                if ($this->isExcluded($path, $basePath)) {
                    continue;
                }

                $files[] = $path;
            }
        }

        return $files;
    }

    protected function isExcluded(string $path, string $basePath): bool
    {
        $relative = $this->relativePath($path, $basePath);

        foreach ($this->excludePatterns as $pattern) {
            if (fnmatch($pattern, $relative)) {
                return true;
            }
        }

        return false;
    }

    protected function relativePath(string $path, string $basePath): string
    {
        return ltrim(str_replace($basePath, '', $path), '/');
    }

    protected function isRegex(string $pattern): bool
    {
        return @preg_match($pattern, '') !== false && strlen($pattern) > 2
            && in_array($pattern[0], ['/', '#', '~']);
    }

    protected function constraintMatches(string $current, string $rule): bool
    {
        // Simple heuristic: if rule says "<3.0" and current starts with "^2" or "~2", match
        if (preg_match('/^<(\d+)/', $rule, $m)) {
            $maxMajor = (int) $m[1];
            if (preg_match('/[\^~]?(\d+)/', $current, $cm)) {
                return (int) $cm[1] < $maxMajor;
            }
        }

        return false;
    }
}
