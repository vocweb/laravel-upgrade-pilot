<?php

declare(strict_types=1);

namespace vocweb\UpgradePilot\Assistant\Transformers;

use vocweb\UpgradePilot\Assistant\Contracts\TransformerInterface;
use vocweb\UpgradePilot\Assistant\DTOs\RollbackData;
use vocweb\UpgradePilot\Assistant\DTOs\StepCategory;
use vocweb\UpgradePilot\Assistant\DTOs\StepResult;
use vocweb\UpgradePilot\Assistant\DTOs\VerificationResult;

final class ServiceProviderConsolidationTransformer implements TransformerInterface
{
    /**
     * Framework providers that are auto-discovered in L11 and can be removed.
     *
     * @var array<string>
     */
    private const REMOVABLE_PROVIDERS = [
        'App\\Providers\\AuthServiceProvider',
        'App\\Providers\\BroadcastServiceProvider',
        'App\\Providers\\EventServiceProvider',
        'App\\Providers\\RouteServiceProvider',
    ];

    /**
     * Provider files that can safely be deleted if stock.
     *
     * @var array<string, string>
     */
    private const PROVIDER_FILES = [
        'App\\Providers\\AuthServiceProvider' => 'app/Providers/AuthServiceProvider.php',
        'App\\Providers\\BroadcastServiceProvider' => 'app/Providers/BroadcastServiceProvider.php',
        'App\\Providers\\EventServiceProvider' => 'app/Providers/EventServiceProvider.php',
        'App\\Providers\\RouteServiceProvider' => 'app/Providers/RouteServiceProvider.php',
    ];

    public function id(): string
    {
        return 'service-provider-consolidation';
    }

    public function description(): string
    {
        return 'Consolidate service providers to bootstrap/providers.php (L11 style)';
    }

    public function upgradeStep(): string
    {
        return '10-to-11';
    }

    public function applicable(string $basePath): bool
    {
        $configPath = $basePath . '/config/app.php';

        if (! file_exists($configPath)) {
            return false;
        }

        $content = (string) file_get_contents($configPath);

        // Check if it contains a providers array with any of the removable providers
        foreach (self::REMOVABLE_PROVIDERS as $provider) {
            if (str_contains($content, $provider)) {
                return true;
            }
        }

        return false;
    }

    public function execute(string $basePath): StepResult
    {
        $configPath = $basePath . '/config/app.php';
        $bootstrapProvidersPath = $basePath . '/bootstrap/providers.php';

        try {
            $configContent = file_get_contents($configPath);

            if ($configContent === false) {
                return $this->failResult('Could not read config/app.php');
            }

            // Extract all providers from config/app.php
            $allProviders = $this->extractProviders($configContent);
            $customProviders = $this->filterCustomProviders($allProviders);

            // Remove providers array from config/app.php
            $newConfigContent = $this->removeProvidersArray($configContent);
            file_put_contents($configPath, $newConfigContent);

            // Generate bootstrap/providers.php
            $bootstrapDir = dirname($bootstrapProvidersPath);
            if (! is_dir($bootstrapDir)) {
                mkdir($bootstrapDir, 0755, true);
            }
            $providersContent = $this->generateBootstrapProviders($customProviders);
            file_put_contents($bootstrapProvidersPath, $providersContent);

            // Delete stock provider files
            $filesDeleted = [];
            foreach (self::PROVIDER_FILES as $providerClass => $relativePath) {
                $fullPath = $basePath . '/' . $relativePath;
                if (file_exists($fullPath)) {
                    unlink($fullPath);
                    $filesDeleted[] = $relativePath;
                }
            }

            $filesModified = array_merge(
                ['config/app.php', 'bootstrap/providers.php'],
                $filesDeleted,
            );

            $diff = $this->generateDiff($customProviders, $filesDeleted);

            return new StepResult(
                stepId: $this->id(),
                category: StepCategory::Transformation,
                success: true,
                description: 'Consolidated service providers to bootstrap/providers.php',
                rollbackData: new RollbackData('file_backup'),
                filesModified: $filesModified,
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

        $bootstrapProvidersPath = $basePath . '/bootstrap/providers.php';
        $configPath = $basePath . '/config/app.php';

        // Check: bootstrap/providers.php exists
        if (file_exists($bootstrapProvidersPath)) {
            $checks[] = 'bootstrap/providers.php exists';

            // Syntax check
            $output = [];
            $returnCode = 0;
            exec('php -l ' . escapeshellarg($bootstrapProvidersPath) . ' 2>&1', $output, $returnCode);

            if ($returnCode === 0) {
                $checks[] = 'bootstrap/providers.php has valid PHP syntax';
            } else {
                $checks[] = 'FAIL: bootstrap/providers.php has syntax errors';
                $warnings[] = implode("\n", $output);
                $passed = false;
            }

            // Check it contains AppServiceProvider
            $content = (string) file_get_contents($bootstrapProvidersPath);
            if (str_contains($content, 'AppServiceProvider')) {
                $checks[] = 'bootstrap/providers.php includes AppServiceProvider';
            } else {
                $checks[] = 'FAIL: bootstrap/providers.php missing AppServiceProvider';
                $passed = false;
            }
        } else {
            $checks[] = 'FAIL: bootstrap/providers.php missing';
            $passed = false;
        }

        // Check: removable providers are gone from config/app.php
        if (file_exists($configPath)) {
            $content = (string) file_get_contents($configPath);
            $hasRemovable = false;

            foreach (self::REMOVABLE_PROVIDERS as $provider) {
                if (str_contains($content, $provider)) {
                    $hasRemovable = true;
                    $warnings[] = "config/app.php still references {$provider}";
                }
            }

            if (! $hasRemovable) {
                $checks[] = 'config/app.php no longer references removable providers';
            }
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
     * Extract provider class names from config/app.php content.
     *
     * @return array<string>
     */
    private function extractProviders(string $content): array
    {
        $providers = [];

        // Match class references in the providers array
        if (preg_match("/'providers'\s*=>\s*\[(.*?)\]/s", $content, $matches)) {
            $body = $matches[1];

            // Match fully qualified class references like App\Providers\AppServiceProvider::class
            if (preg_match_all('/([A-Z][\w\\\\]+)::class/', $body, $classMatches)) {
                $providers = $classMatches[1];
            }
        }

        return $providers;
    }

    /**
     * Filter to keep only custom providers (remove framework and stock app providers).
     *
     * @param array<string> $providers
     * @return array<string>
     */
    private function filterCustomProviders(array $providers): array
    {
        return array_values(array_filter($providers, function (string $provider): bool {
            // Keep AppServiceProvider
            if ($provider === 'App\\Providers\\AppServiceProvider') {
                return true;
            }

            // Remove known removable providers
            if (in_array($provider, self::REMOVABLE_PROVIDERS, true)) {
                return false;
            }

            // Remove Illuminate framework providers
            if (str_starts_with($provider, 'Illuminate\\')) {
                return false;
            }

            // Keep everything else (custom providers)
            return true;
        }));
    }

    /**
     * Remove the providers array from config/app.php content.
     */
    private function removeProvidersArray(string $content): string
    {
        // Remove the entire 'providers' => [...] block
        $result = preg_replace(
            "/\s*['\"]providers['\"]\s*=>\s*\[.*?\],?\n/s",
            "\n",
            $content,
        );

        return $result ?? $content;
    }

    /**
     * Generate the bootstrap/providers.php file content.
     *
     * @param array<string> $providers
     */
    private function generateBootstrapProviders(array $providers): string
    {
        $lines = [];
        $lines[] = '<?php';
        $lines[] = '';
        $lines[] = 'return [';

        foreach ($providers as $provider) {
            $lines[] = '    ' . $provider . '::class,';
        }

        $lines[] = '];';
        $lines[] = '';

        return implode("\n", $lines);
    }

    /**
     * @param array<string> $customProviders
     * @param array<string> $filesDeleted
     */
    private function generateDiff(array $customProviders, array $filesDeleted): string
    {
        $lines = [];
        $lines[] = '--- config/app.php (providers array removed)';
        $lines[] = '+++ bootstrap/providers.php (created)';
        $lines[] = '';

        foreach ($filesDeleted as $file) {
            $lines[] = '- Removed: ' . $file;
        }

        $lines[] = '+ Created: bootstrap/providers.php with ' . count($customProviders) . ' custom provider(s)';

        return implode("\n", $lines);
    }

    private function failResult(string $error): StepResult
    {
        return new StepResult(
            stepId: $this->id(),
            category: StepCategory::Transformation,
            success: false,
            description: 'Failed to consolidate service providers',
            rollbackData: new RollbackData('none'),
            error: $error,
        );
    }
}
