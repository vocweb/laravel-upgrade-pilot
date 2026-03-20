<?php

namespace vocweb\UpgradePilot\Analysis;

use Illuminate\Support\Collection;
use vocweb\UpgradePilot\BreakingChanges\ChangeDatabase;
use vocweb\UpgradePilot\CodeScanner\CodeScanner;
use vocweb\UpgradePilot\PackageScanner\PackagistClient;

class ProjectAnalyzer
{
    public function __construct(
        protected VersionDetector $versionDetector,
        protected ChangeDatabase $changeDatabase,
        protected RiskCalculator $riskCalculator,
        protected PackagistClient $packagistClient,
        protected array $config = [],
    ) {}

    /**
     * Run full analysis for upgrading to a target Laravel version.
     */
    public function analyze(?int $targetMajor = null, ?string $basePath = null): AnalysisResult
    {
        $basePath ??= base_path();

        // 1. Detect versions
        $currentVersion = $this->versionDetector->detectLaravelVersion($basePath);
        if (! $currentVersion) {
            throw new \RuntimeException('Could not detect current Laravel version. Is this a Laravel project?');
        }

        $currentMajor = $this->versionDetector->getMajorVersion($currentVersion);
        $targetMajor ??= $this->changeDatabase->getLatestTargetVersion();

        if ($targetMajor <= $currentMajor) {
            throw new \RuntimeException(
                "Target version (Laravel {$targetMajor}) must be higher than current (Laravel {$currentMajor})."
            );
        }

        // 2. PHP compatibility
        $phpVersion = $this->versionDetector->detectPhpVersion();
        $requiredPhp = $this->versionDetector->getRequiredPhpVersion($targetMajor);
        $phpCompatible = version_compare($phpVersion, $requiredPhp, '>=');

        // 3. Check required extensions
        $requiredExtensions = $this->changeDatabase->getRequiredExtensions($currentMajor, $targetMajor);
        $installedExtensions = $this->versionDetector->getPhpExtensions();
        $missingExtensions = array_diff($requiredExtensions, array_map('strtolower', $installedExtensions));

        // 4. Get breaking changes and scan codebase
        $allChanges = $this->changeDatabase->getChanges($currentMajor, $targetMajor);
        $codeScanner = new CodeScanner(
            $this->config['scan_directories'] ?? null,
            $this->config['exclude_patterns'] ?? null,
        );
        $breakingChanges = $codeScanner->scan($allChanges, $basePath);

        // 5. Separate deprecations from breaking changes
        $deprecations = $breakingChanges->where('severity', 'deprecation')->values();
        $breakingOnly = $breakingChanges->where('severity', '!=', 'deprecation')->values();

        // 6. Package compatibility
        $installedPackages = $this->versionDetector->getInstalledPackages($basePath);
        $packageIssues = $this->packagistClient->checkCompatibility($installedPackages, $targetMajor);

        // Filter to only problematic packages
        $problematicPackages = $packageIssues->whereNotIn('status', ['compatible'])->values();

        // 7. Config file differences (stub check)
        $configDiffs = $this->checkConfigDifferences($currentMajor, $targetMajor, $basePath);

        // 8. Calculate risk
        $autoFixable = $this->riskCalculator->calculateAutoFixable($breakingOnly);
        $versionGap = $targetMajor - $currentMajor;

        $riskScore = $this->riskCalculator->calculate(
            $phpCompatible,
            $breakingOnly,
            $problematicPackages,
            $deprecations,
            $versionGap,
        );

        $riskLevel = $this->riskCalculator->getLevel($riskScore);
        $estimatedEffort = $this->riskCalculator->estimateEffort($breakingOnly, $problematicPackages, $autoFixable);

        // 9. Build stats
        $stats = [
            'total_breaking_changes' => $breakingOnly->count(),
            'total_deprecations' => $deprecations->count(),
            'total_package_issues' => $problematicPackages->count(),
            'total_config_diffs' => $configDiffs->count(),
            'files_affected' => $breakingOnly->sum('match_count'),
            'packages_scanned' => count($installedPackages),
            'version_gap' => $versionGap,
        ];

        return new AnalysisResult(
            currentVersion: $currentVersion,
            currentMajor: $currentMajor,
            targetMajor: $targetMajor,
            phpVersion: $phpVersion,
            requiredPhpVersion: $requiredPhp,
            phpCompatible: $phpCompatible,
            riskScore: $riskScore,
            riskLevel: $riskLevel,
            breakingChanges: $breakingOnly,
            packageIssues: $problematicPackages,
            deprecations: $deprecations,
            configDiffs: $configDiffs,
            stats: $stats,
            autoFixablePercent: $autoFixable,
            estimatedEffort: $estimatedEffort,
            missingExtensions: array_values($missingExtensions),
        );
    }

    /**
     * Check for config file differences between versions.
     */
    protected function checkConfigDifferences(int $fromMajor, int $toMajor, string $basePath): Collection
    {
        // Check for common config files that need updating
        $configChecks = [
            'config/app.php' => 'Application configuration',
            'config/auth.php' => 'Authentication configuration',
            'config/cache.php' => 'Cache configuration',
            'config/database.php' => 'Database configuration',
            'config/logging.php' => 'Logging configuration',
            'config/mail.php' => 'Mail configuration',
            'config/queue.php' => 'Queue configuration',
            'config/session.php' => 'Session configuration',
        ];

        // For Laravel 11+, check if the app still uses the old structure
        $diffs = collect();

        if ($toMajor >= 11 && $fromMajor < 11) {
            // Laravel 11 slimmed down the app structure
            $oldFiles = [
                'app/Http/Kernel.php' => 'HTTP Kernel removed in Laravel 11 — middleware registered in bootstrap/app.php',
                'app/Console/Kernel.php' => 'Console Kernel removed in Laravel 11 — use routes/console.php',
                'app/Exceptions/Handler.php' => 'Exception Handler removed in Laravel 11 — use bootstrap/app.php',
            ];

            foreach ($oldFiles as $file => $message) {
                if (file_exists($basePath . '/' . $file)) {
                    $diffs->push([
                        'file' => $file,
                        'type' => 'structure_change',
                        'severity' => 'medium',
                        'message' => $message,
                    ]);
                }
            }
        }

        if ($toMajor >= 12 && $fromMajor < 12) {
            // Laravel 12 changes
            $diffs->push([
                'file' => 'composer.json',
                'type' => 'dependency',
                'severity' => 'high',
                'message' => 'Carbon 2.x support removed — must use Carbon 3.x',
            ]);
        }

        foreach ($configChecks as $file => $description) {
            if (file_exists($basePath . '/' . $file)) {
                $diffs->push([
                    'file' => $file,
                    'type' => 'config_review',
                    'severity' => 'low',
                    'message' => "Review {$description} for new options in Laravel {$toMajor}",
                ]);
            }
        }

        return $diffs;
    }
}
