<?php

declare(strict_types=1);

namespace vocweb\UpgradePilot\ConfigDiff;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;

class ConfigComparator
{
    public function __construct(
        protected readonly SkeletonFetcher $fetcher,
        protected readonly DiffFormatter $formatter,
    ) {}

    /**
     * Compare all config files against the target version skeleton.
     *
     * @param string $basePath The Laravel application base path
     * @param int $targetMajor The target Laravel major version
     * @return Collection<int, array{file: string, diffs: array, formatted: string, added_count: int, removed_count: int, changed_count: int}>
     */
    public function compare(string $basePath, int $targetMajor): Collection
    {
        $results = collect();
        $configDir = $basePath . '/config';

        if (!File::isDirectory($configDir)) {
            return $results;
        }

        foreach ($this->fetcher->getConfigFiles() as $configFile) {
            $localPath = $basePath . '/' . $configFile;

            if (!File::exists($localPath)) {
                continue;
            }

            $skeletonContent = $this->fetcher->fetch($configFile, $targetMajor);

            if ($skeletonContent === null) {
                continue;
            }

            $localKeys = $this->extractConfigKeys(File::get($localPath));
            $skeletonKeys = $this->extractConfigKeys($skeletonContent);

            $diffs = $this->computeDiffs($localKeys, $skeletonKeys);

            if (!empty($diffs)) {
                $results->push([
                    'file' => $configFile,
                    'diffs' => $diffs,
                    'formatted' => $this->formatter->format($diffs, $configFile),
                    'added_count' => count(array_filter($diffs, fn (array $d): bool => $d['type'] === 'added')),
                    'removed_count' => count(array_filter($diffs, fn (array $d): bool => $d['type'] === 'removed')),
                    'changed_count' => count(array_filter($diffs, fn (array $d): bool => $d['type'] === 'changed')),
                ]);
            }
        }

        return $results;
    }

    /**
     * Extract config keys from PHP config file content.
     * Uses regex to find array keys — works for standard Laravel config format.
     *
     * @return array<string, mixed>
     */
    protected function extractConfigKeys(string $content): array
    {
        $keys = [];

        // Match 'key' => value patterns
        preg_match_all("/['\"]([\\w.\\-]+)['\"]\\s*=>/", $content, $matches);

        foreach ($matches[1] as $key) {
            $keys[$key] = true;
        }

        return $keys;
    }

    /**
     * Compute differences between local and skeleton config keys.
     *
     * @param array<string, mixed> $localKeys
     * @param array<string, mixed> $skeletonKeys
     * @return array<int, array{key: string, type: string, old: mixed, new: mixed}>
     */
    protected function computeDiffs(array $localKeys, array $skeletonKeys): array
    {
        $diffs = [];

        // Keys in skeleton but not in local (new keys added in target version)
        foreach ($skeletonKeys as $key => $value) {
            if (!isset($localKeys[$key])) {
                $diffs[] = [
                    'key' => $key,
                    'type' => 'added',
                    'old' => null,
                    'new' => $value,
                ];
            }
        }

        // Keys in local but not in skeleton (removed in target version)
        foreach ($localKeys as $key => $value) {
            if (!isset($skeletonKeys[$key])) {
                $diffs[] = [
                    'key' => $key,
                    'type' => 'removed',
                    'old' => $value,
                    'new' => null,
                ];
            }
        }

        return $diffs;
    }
}
