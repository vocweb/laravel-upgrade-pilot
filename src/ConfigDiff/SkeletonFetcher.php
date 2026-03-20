<?php

declare(strict_types=1);

namespace vocweb\UpgradePilot\ConfigDiff;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SkeletonFetcher
{
    protected const GITHUB_RAW_URL = 'https://raw.githubusercontent.com/laravel/laravel';

    protected int $cacheTtl;

    public function __construct(int $cacheTtl = 86400)
    {
        $this->cacheTtl = $cacheTtl;
    }

    /**
     * Fetch a config file from the Laravel skeleton for a specific version.
     *
     * @param string $configFile e.g. "config/app.php"
     * @param int $majorVersion e.g. 12
     * @return string|null File contents or null if not found
     */
    public function fetch(string $configFile, int $majorVersion): ?string
    {
        $tag = $this->resolveTag($majorVersion);
        $cacheKey = "upgrade-pilot:skeleton:{$tag}:{$configFile}";

        return Cache::remember($cacheKey, $this->cacheTtl, function () use ($configFile, $tag) {
            try {
                $url = self::GITHUB_RAW_URL . "/{$tag}/{$configFile}";
                $response = Http::timeout(15)->get($url);

                if ($response->successful()) {
                    return $response->body();
                }
            } catch (\Exception $e) {
                Log::warning("UpgradePilot: Failed to fetch skeleton file {$configFile}", [
                    'error' => $e->getMessage(),
                ]);
            }

            return null;
        });
    }

    /**
     * Resolve the GitHub tag for a major version.
     * Uses release tags: v11.0.0, v12.0.0, etc.
     */
    protected function resolveTag(int $majorVersion): string
    {
        return "v{$majorVersion}.0.0";
    }

    /**
     * Get all config file names available in a Laravel version.
     *
     * @return string[]
     */
    public function getConfigFiles(): array
    {
        return [
            'config/app.php',
            'config/auth.php',
            'config/broadcasting.php',
            'config/cache.php',
            'config/database.php',
            'config/filesystems.php',
            'config/logging.php',
            'config/mail.php',
            'config/queue.php',
            'config/services.php',
            'config/session.php',
        ];
    }
}
