<?php

namespace vocweb\UpgradePilot\PackageScanner;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class PackagistClient
{
    protected string $apiUrl;

    protected int $timeout;

    protected int $cacheTtl;

    /**
     * Laravel first-party packages (always compatible with matching version).
     */
    protected array $laravelFirstParty = [
        'laravel/framework',
        'laravel/sanctum',
        'laravel/passport',
        'laravel/socialite',
        'laravel/telescope',
        'laravel/horizon',
        'laravel/cashier',
        'laravel/scout',
        'laravel/fortify',
        'laravel/jetstream',
        'laravel/breeze',
        'laravel/dusk',
        'laravel/pint',
        'laravel/sail',
        'laravel/pennant',
        'laravel/prompts',
        'laravel/reverb',
        'laravel/pulse',
        'laravel/folio',
        'laravel/precognition',
    ];

    public function __construct()
    {
        $config = config('upgrade-pilot.packagist') ?? [];
        $this->apiUrl = $config['api_url'] ?? 'https://repo.packagist.org/p2/';
        $this->timeout = $config['timeout'] ?? 15;
        $this->cacheTtl = $config['cache_ttl'] ?? 3600;
    }

    /**
     * Check compatibility of all installed packages against target Laravel version.
     *
     * @param  array  $installedPackages  From VersionDetector::getInstalledPackages()
     * @return Collection Collection of PackageCheckResult arrays
     */
    public function checkCompatibility(array $installedPackages, int $targetLaravelMajor): Collection
    {
        $results = collect();

        foreach ($installedPackages as $name => $info) {
            // Skip Laravel framework itself
            if ($name === 'laravel/framework') {
                continue;
            }

            // Skip PHP extensions and platform packages
            if (str_starts_with($name, 'ext-') || str_starts_with($name, 'php')) {
                continue;
            }

            // First-party Laravel packages always have a matching version
            if (in_array($name, $this->laravelFirstParty)) {
                $results->push([
                    'name' => $name,
                    'current_version' => $info['version'],
                    'status' => 'compatible',
                    'message' => "First-party package — update to latest for Laravel {$targetLaravelMajor}",
                    'latest_version' => null,
                    'required_constraint' => "^{$targetLaravelMajor}.0",
                ]);

                continue;
            }

            $result = $this->checkPackage($name, $info['version'], $targetLaravelMajor);
            $results->push($result);
        }

        return $results->sortBy(function ($r) {
            return match ($r['status']) {
                'incompatible' => 0,
                'abandoned' => 1,
                'needs_upgrade' => 2,
                'unknown' => 3,
                'compatible' => 4,
                default => 5,
            };
        })->values();
    }

    /**
     * Check a single package compatibility.
     */
    public function checkPackage(string $name, string $currentVersion, int $targetLaravelMajor): array
    {
        $packageData = $this->fetchPackageData($name);

        if (! $packageData) {
            return [
                'name' => $name,
                'current_version' => $currentVersion,
                'status' => 'unknown',
                'message' => 'Could not fetch package information from Packagist',
                'latest_version' => null,
                'required_constraint' => null,
            ];
        }

        // Check if package is abandoned
        if (! empty($packageData['abandoned'])) {
            $replacement = is_string($packageData['abandoned']) ? $packageData['abandoned'] : null;

            return [
                'name' => $name,
                'current_version' => $currentVersion,
                'status' => 'abandoned',
                'message' => $replacement
                    ? "Package is abandoned. Suggested replacement: {$replacement}"
                    : 'Package is abandoned with no suggested replacement',
                'latest_version' => $this->getLatestStableVersion($packageData),
                'replacement' => $replacement,
                'required_constraint' => null,
            ];
        }

        // Check if any version supports the target Laravel
        $compatibleVersion = $this->findCompatibleVersion($packageData, $targetLaravelMajor);

        if ($compatibleVersion) {
            $isCurrentCompatible = $this->versionSatisfies($currentVersion, $compatibleVersion['constraint']);

            return [
                'name' => $name,
                'current_version' => $currentVersion,
                'status' => $isCurrentCompatible ? 'compatible' : 'needs_upgrade',
                'message' => $isCurrentCompatible
                    ? 'Compatible with target Laravel version'
                    : "Needs upgrade to {$compatibleVersion['version']}",
                'latest_version' => $compatibleVersion['version'],
                'required_constraint' => $compatibleVersion['constraint'],
            ];
        }

        // Check last update date
        $latestVersion = $this->getLatestStableVersion($packageData);
        $lastUpdate = $packageData['versions'][$latestVersion]['time'] ?? null;

        return [
            'name' => $name,
            'current_version' => $currentVersion,
            'status' => 'incompatible',
            'message' => "No version found compatible with Laravel {$targetLaravelMajor}",
            'latest_version' => $latestVersion,
            'last_updated' => $lastUpdate,
            'required_constraint' => null,
        ];
    }

    /**
     * Fetch package data from Packagist API with caching.
     */
    protected function fetchPackageData(string $name): ?array
    {
        $cacheKey = "upgrade-pilot:packagist:{$name}";

        $cached = Cache::get($cacheKey);

        if ($cached !== null) {
            return $cached;
        }

        try {
            $response = Http::timeout($this->timeout)
                ->get($this->apiUrl . $name . '.json');

            if ($response->successful()) {
                $data = $response->json();
                $packageData = $data['packages'][$name] ?? null;

                if ($packageData !== null) {
                    Cache::put($cacheKey, $packageData, $this->cacheTtl);
                }

                return $packageData;
            }
        } catch (\Exception $e) {
            Log::warning("UpgradePilot: Failed to fetch package data for {$name}", [
                'error' => $e->getMessage(),
            ]);
        }

        return null;
    }

    /**
     * Find a version of the package that requires the target Laravel version.
     */
    protected function findCompatibleVersion(array $packageData, int $targetMajor): ?array
    {
        if (! is_array($packageData)) {
            return null;
        }

        // Packagist p2 API returns array of version entries
        foreach ($packageData as $versionData) {
            if (! is_array($versionData)) {
                continue;
            }

            $version = $versionData['version'] ?? '';

            // Skip dev versions
            if (str_contains($version, 'dev') || str_contains($version, 'alpha') || str_contains($version, 'beta')) {
                continue;
            }

            $requires = $versionData['require'] ?? [];
            $laravelConstraint = $requires['laravel/framework']
                ?? $requires['illuminate/support']
                ?? $requires['illuminate/database']
                ?? null;

            if ($laravelConstraint && $this->constraintAllowsMajor($laravelConstraint, $targetMajor)) {
                return [
                    'version' => $version,
                    'constraint' => $laravelConstraint,
                ];
            }
        }

        return null;
    }

    /**
     * Check if a constraint string allows a specific major version.
     */
    protected function constraintAllowsMajor(string $constraint, int $major): bool
    {
        // Parse common constraint patterns
        // ^12.0, ~12.0, >=12.0, 12.*, ^11.0|^12.0|^13.0
        $parts = preg_split('/\s*\|\|?\s*/', $constraint);

        foreach ($parts as $part) {
            $part = trim($part);

            if (preg_match('/[\^~](\d+)/', $part, $m)) {
                if ((int) $m[1] === $major) {
                    return true;
                }
            }

            if (preg_match('/>=?\s*(\d+)/', $part, $m)) {
                if ((int) $m[1] <= $major) {
                    return true;
                }
            }

            if (preg_match('/(\d+)\.\*/', $part, $m)) {
                if ((int) $m[1] === $major) {
                    return true;
                }
            }
        }

        return false;
    }

    protected function getLatestStableVersion(array $packageData): ?string
    {
        if (! is_array($packageData)) {
            return null;
        }

        foreach ($packageData as $versionData) {
            if (! is_array($versionData)) {
                continue;
            }
            $v = $versionData['version'] ?? '';
            if (! str_contains($v, 'dev') && ! str_contains($v, 'alpha') && ! str_contains($v, 'RC')) {
                return $v;
            }
        }

        return null;
    }

    protected function versionSatisfies(string $current, string $constraint): bool
    {
        // Simplified: just check if current major matches constraint major
        $currentMajor = (int) $current;

        return $this->constraintAllowsMajor($constraint, $currentMajor);
    }
}
