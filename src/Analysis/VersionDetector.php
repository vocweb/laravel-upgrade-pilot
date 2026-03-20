<?php

namespace vocweb\UpgradePilot\Analysis;

class VersionDetector
{
    /**
     * Detect current Laravel framework version from composer.lock.
     */
    public function detectLaravelVersion(?string $basePath = null): ?string
    {
        $basePath ??= base_path();
        $lockFile = $basePath . '/composer.lock';

        if (! file_exists($lockFile)) {
            return $this->detectFromInstalledVersions($basePath);
        }

        $lock = json_decode(file_get_contents($lockFile), true);
        if (! $lock) {
            return null;
        }

        $packages = array_merge($lock['packages'] ?? [], $lock['packages-dev'] ?? []);

        foreach ($packages as $package) {
            if ($package['name'] === 'laravel/framework') {
                return $this->normalizeVersion($package['version']);
            }
        }

        return null;
    }

    /**
     * Get the constraint string from composer.json.
     */
    public function getLaravelConstraint(?string $basePath = null): ?string
    {
        $basePath ??= base_path();
        $composerJson = $basePath . '/composer.json';

        if (! file_exists($composerJson)) {
            return null;
        }

        $composer = json_decode(file_get_contents($composerJson), true);

        return $composer['require']['laravel/framework'] ?? null;
    }

    /**
     * Detect current PHP version.
     */
    public function detectPhpVersion(): string
    {
        return PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION . '.' . PHP_RELEASE_VERSION;
    }

    /**
     * Get installed PHP extensions.
     */
    public function getPhpExtensions(): array
    {
        return get_loaded_extensions();
    }

    /**
     * Get the major version number.
     */
    public function getMajorVersion(string $version): int
    {
        $parts = explode('.', ltrim($version, 'v'));

        return (int) ($parts[0] ?? 0);
    }

    /**
     * Extract all installed packages from composer.lock.
     *
     * @return array<string, array{name: string, version: string, description: string}>
     */
    public function getInstalledPackages(?string $basePath = null): array
    {
        $basePath ??= base_path();
        $lockFile = $basePath . '/composer.lock';

        if (! file_exists($lockFile)) {
            return [];
        }

        $lock = json_decode(file_get_contents($lockFile), true);
        if (! $lock) {
            return [];
        }

        $result = [];
        $allPackages = array_merge($lock['packages'] ?? [], $lock['packages-dev'] ?? []);

        foreach ($allPackages as $package) {
            $result[$package['name']] = [
                'name' => $package['name'],
                'version' => $this->normalizeVersion($package['version']),
                'description' => $package['description'] ?? '',
                'require' => $package['require'] ?? [],
                'abandoned' => $package['abandoned'] ?? false,
            ];
        }

        return $result;
    }

    /**
     * Determine the PHP version required by a target Laravel version.
     */
    public function getRequiredPhpVersion(int $targetMajor): string
    {
        return match ($targetMajor) {
            9 => '8.0',
            10 => '8.1',
            11 => '8.2',
            12 => '8.2',
            13 => '8.3',
            14 => '8.4',
            default => '8.2',
        };
    }

    protected function normalizeVersion(string $version): string
    {
        return ltrim($version, 'v');
    }

    protected function detectFromInstalledVersions(string $basePath): ?string
    {
        // Fallback: check installed.json in vendor
        $installedFile = $basePath . '/vendor/composer/installed.json';

        if (! file_exists($installedFile)) {
            // Last resort: use application version constant
            if (defined('Illuminate\Foundation\Application::VERSION')) {
                return \Illuminate\Foundation\Application::VERSION;
            }

            return null;
        }

        $installed = json_decode(file_get_contents($installedFile), true);
        $packages = $installed['packages'] ?? $installed;

        foreach ($packages as $package) {
            if ($package['name'] === 'laravel/framework') {
                return $this->normalizeVersion($package['version']);
            }
        }

        return null;
    }
}
