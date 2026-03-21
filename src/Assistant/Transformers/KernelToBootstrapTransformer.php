<?php

declare(strict_types=1);

namespace vocweb\UpgradePilot\Assistant\Transformers;

use vocweb\UpgradePilot\Assistant\Contracts\TransformerInterface;
use vocweb\UpgradePilot\Assistant\DTOs\RollbackData;
use vocweb\UpgradePilot\Assistant\DTOs\StepCategory;
use vocweb\UpgradePilot\Assistant\DTOs\StepResult;
use vocweb\UpgradePilot\Assistant\DTOs\VerificationResult;

final class KernelToBootstrapTransformer implements TransformerInterface
{
    /**
     * Framework middleware included by default in Laravel 11.
     * These should NOT be added to the generated bootstrap/app.php.
     *
     * @var array<string>
     */
    private const FRAMEWORK_GLOBAL_MIDDLEWARE = [
        'Illuminate\\Http\\Middleware\\HandleCors',
        'Illuminate\\Foundation\\Http\\Middleware\\ValidatePostSize',
        'Illuminate\\Foundation\\Http\\Middleware\\TrimStrings',
        'Illuminate\\Foundation\\Http\\Middleware\\ConvertEmptyStringsToNull',
        'Illuminate\\Http\\Middleware\\TrustProxies',
        'Illuminate\\Foundation\\Http\\Middleware\\PreventRequestsDuringMaintenance',
        'Illuminate\\Http\\Middleware\\ValidatePostSize',
    ];

    /**
     * @var array<string>
     */
    private const FRAMEWORK_WEB_MIDDLEWARE = [
        'Illuminate\\Cookie\\Middleware\\EncryptCookies',
        'Illuminate\\Cookie\\Middleware\\AddQueuedCookiesToResponse',
        'Illuminate\\Session\\Middleware\\StartSession',
        'Illuminate\\View\\Middleware\\ShareErrorsFromSession',
        'Illuminate\\Foundation\\Http\\Middleware\\VerifyCsrfToken',
        'Illuminate\\Routing\\Middleware\\SubstituteBindings',
    ];

    /**
     * @var array<string>
     */
    private const FRAMEWORK_API_MIDDLEWARE = [
        'Illuminate\\Routing\\Middleware\\ThrottleRequests',
        'Illuminate\\Routing\\Middleware\\SubstituteBindings',
    ];

    /**
     * Standard middleware aliases shipped with Laravel 11.
     * Only aliases pointing to framework classes are considered default.
     *
     * @var array<string, string>
     */
    private const FRAMEWORK_ALIASES = [
        'auth' => 'Illuminate\\Auth\\Middleware\\Authenticate',
        'auth.basic' => 'Illuminate\\Auth\\Middleware\\AuthenticateWithBasicAuth',
        'auth.session' => 'Illuminate\\Session\\Middleware\\AuthenticateSession',
        'cache.headers' => 'Illuminate\\Http\\Middleware\\SetCacheHeaders',
        'can' => 'Illuminate\\Auth\\Middleware\\Authorize',
        'guest' => 'Illuminate\\Auth\\Middleware\\RedirectIfAuthenticated',
        'password.confirm' => 'Illuminate\\Auth\\Middleware\\RequirePassword',
        'precognitive' => 'Illuminate\\Foundation\\Http\\Middleware\\HandlePrecognitiveRequests',
        'signed' => 'Illuminate\\Routing\\Middleware\\ValidateSignature',
        'throttle' => 'Illuminate\\Routing\\Middleware\\ThrottleRequests',
        'verified' => 'Illuminate\\Auth\\Middleware\\EnsureEmailIsVerified',
    ];

    public function id(): string
    {
        return 'kernel-to-bootstrap';
    }

    public function description(): string
    {
        return 'Migrate HTTP Kernel to bootstrap/app.php';
    }

    public function upgradeStep(): string
    {
        return '10-to-11';
    }

    public function applicable(string $basePath): bool
    {
        return file_exists($basePath . '/app/Http/Kernel.php');
    }

    public function execute(string $basePath): StepResult
    {
        $kernelPath = $basePath . '/app/Http/Kernel.php';
        $bootstrapPath = $basePath . '/bootstrap/app.php';

        try {
            $kernelContent = file_get_contents($kernelPath);

            if ($kernelContent === false) {
                return $this->failResult('Could not read Kernel.php');
            }

            // Parse middleware from Kernel.php
            $globalMiddleware = $this->extractArrayProperty($kernelContent, 'middleware');
            $middlewareGroups = $this->extractGroupsProperty($kernelContent, 'middlewareGroups');
            $middlewareAliases = $this->extractAssocProperty($kernelContent, 'middlewareAliases');

            // Filter out framework defaults, keep only custom middleware
            $customGlobal = $this->filterFrameworkMiddleware($globalMiddleware, self::FRAMEWORK_GLOBAL_MIDDLEWARE);
            $customWeb = $this->filterFrameworkMiddleware($middlewareGroups['web'] ?? [], self::FRAMEWORK_WEB_MIDDLEWARE);
            $customApi = $this->filterFrameworkMiddleware($middlewareGroups['api'] ?? [], self::FRAMEWORK_API_MIDDLEWARE);
            $customAliases = $this->filterFrameworkAliases($middlewareAliases);

            // Filter out custom groups that aren't 'web' or 'api'
            $customGroups = array_diff_key($middlewareGroups, ['web' => true, 'api' => true]);

            // Save old bootstrap/app.php for diff
            $oldBootstrap = file_exists($bootstrapPath) ? file_get_contents($bootstrapPath) : '';

            // Generate new bootstrap/app.php
            $newBootstrap = $this->generateBootstrapApp(
                $customGlobal,
                $customWeb,
                $customApi,
                $customAliases,
                $customGroups,
            );

            // Ensure bootstrap directory exists
            $bootstrapDir = dirname($bootstrapPath);
            if (! is_dir($bootstrapDir)) {
                mkdir($bootstrapDir, 0755, true);
            }

            file_put_contents($bootstrapPath, $newBootstrap);

            // Delete Kernel.php
            unlink($kernelPath);

            // Generate diff
            $diff = $this->generateDiff($oldBootstrap, $newBootstrap, $kernelContent);

            return new StepResult(
                stepId: $this->id(),
                category: StepCategory::Transformation,
                success: true,
                description: 'Migrated HTTP Kernel to bootstrap/app.php (L11 style)',
                rollbackData: new RollbackData('file_backup'),
                filesModified: ['bootstrap/app.php', 'app/Http/Kernel.php'],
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

        $bootstrapPath = $basePath . '/bootstrap/app.php';
        $kernelPath = $basePath . '/app/Http/Kernel.php';

        // Check: bootstrap/app.php exists
        if (file_exists($bootstrapPath)) {
            $checks[] = 'bootstrap/app.php exists';
        } else {
            $checks[] = 'FAIL: bootstrap/app.php missing';
            $passed = false;
        }

        // Check: valid PHP syntax
        if (file_exists($bootstrapPath)) {
            $output = [];
            $returnCode = 0;
            exec('php -l ' . escapeshellarg($bootstrapPath) . ' 2>&1', $output, $returnCode);

            if ($returnCode === 0) {
                $checks[] = 'bootstrap/app.php has valid PHP syntax';
            } else {
                $checks[] = 'FAIL: bootstrap/app.php has syntax errors';
                $warnings[] = implode("\n", $output);
                $passed = false;
            }
        }

        // Check: Kernel.php removed
        if (! file_exists($kernelPath)) {
            $checks[] = 'app/Http/Kernel.php removed';
        } else {
            $checks[] = 'FAIL: app/Http/Kernel.php still exists';
            $passed = false;
        }

        // Check: L11 structure present
        if (file_exists($bootstrapPath)) {
            $content = file_get_contents($bootstrapPath);

            if ($content !== false && str_contains($content, 'Application::configure(')) {
                $checks[] = 'bootstrap/app.php uses L11 Application::configure() pattern';
            } else {
                $checks[] = 'FAIL: bootstrap/app.php missing L11 Application::configure() pattern';
                $passed = false;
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
     * Extract a simple array property (e.g., protected $middleware = [...]).
     *
     * @return array<string>
     */
    private function extractArrayProperty(string $content, string $property): array
    {
        $pattern = '/protected\s+\$' . preg_quote($property, '/') . '\s*=\s*\[(.*?)\];/s';

        if (! preg_match($pattern, $content, $matches)) {
            return [];
        }

        return $this->parseClassReferences($matches[1]);
    }

    /**
     * Extract middleware groups (associative array of arrays).
     *
     * @return array<string, array<string>>
     */
    private function extractGroupsProperty(string $content, string $property): array
    {
        $pattern = '/protected\s+\$' . preg_quote($property, '/') . '\s*=\s*\[(.*?)\n\s*\];/s';

        if (! preg_match($pattern, $content, $matches)) {
            return [];
        }

        $body = $matches[1];
        $groups = [];

        // Match each group: 'name' => [...]
        if (preg_match_all("/['\"](\w+)['\"]\s*=>\s*\[(.*?)\]/s", $body, $groupMatches, PREG_SET_ORDER)) {
            foreach ($groupMatches as $groupMatch) {
                $groupName = $groupMatch[1];
                $groups[$groupName] = $this->parseClassReferences($groupMatch[2]);
            }
        }

        return $groups;
    }

    /**
     * Extract an associative array property (e.g., protected $middlewareAliases = [...]).
     *
     * @return array<string, string>
     */
    private function extractAssocProperty(string $content, string $property): array
    {
        $pattern = '/protected\s+\$' . preg_quote($property, '/') . '\s*=\s*\[(.*?)\];/s';

        if (! preg_match($pattern, $content, $matches)) {
            return [];
        }

        $body = $matches[1];
        $aliases = [];

        // Match: 'alias' => \Class::class or 'alias' => Class::class
        if (preg_match_all("/['\"](\w+)['\"]\s*=>\s*\\\\?([\w\\\\]+)::class/", $body, $aliasMatches, PREG_SET_ORDER)) {
            foreach ($aliasMatches as $aliasMatch) {
                $aliases[$aliasMatch[1]] = ltrim($aliasMatch[2], '\\');
            }
        }

        return $aliases;
    }

    /**
     * Parse class references from an array body string.
     *
     * @return array<string>
     */
    private function parseClassReferences(string $arrayBody): array
    {
        $classes = [];

        // Match \Namespace\Class::class (with optional concatenation like . ':api')
        if (preg_match_all('/\\\\?([\w\\\\]+)::class/', $arrayBody, $matches)) {
            foreach ($matches[1] as $class) {
                $classes[] = ltrim($class, '\\');
            }
        }

        return $classes;
    }

    /**
     * Filter out framework middleware, returning only custom ones.
     *
     * @param array<string> $middleware
     * @param array<string> $frameworkDefaults
     * @return array<string>
     */
    private function filterFrameworkMiddleware(array $middleware, array $frameworkDefaults): array
    {
        return array_values(array_filter(
            $middleware,
            fn (string $class): bool => ! in_array($class, $frameworkDefaults, true),
        ));
    }

    /**
     * Filter out framework-default aliases, returning only custom ones.
     *
     * @param array<string, string> $aliases
     * @return array<string, string>
     */
    private function filterFrameworkAliases(array $aliases): array
    {
        $custom = [];

        foreach ($aliases as $name => $class) {
            // If the alias exists in framework defaults AND points to the same framework class, skip it
            if (isset(self::FRAMEWORK_ALIASES[$name]) && self::FRAMEWORK_ALIASES[$name] === $class) {
                continue;
            }

            $custom[$name] = $class;
        }

        return $custom;
    }

    /**
     * Generate the L11-style bootstrap/app.php content.
     *
     * @param array<string> $customGlobal
     * @param array<string> $customWeb
     * @param array<string> $customApi
     * @param array<string, string> $customAliases
     * @param array<string, array<string>> $customGroups
     */
    private function generateBootstrapApp(
        array $customGlobal,
        array $customWeb,
        array $customApi,
        array $customAliases,
        array $customGroups,
    ): string {
        $middlewareBody = $this->buildMiddlewareBody(
            $customGlobal,
            $customWeb,
            $customApi,
            $customAliases,
            $customGroups,
        );

        $lines = [];
        $lines[] = '<?php';
        $lines[] = '';
        $lines[] = 'use Illuminate\Foundation\Application;';
        $lines[] = 'use Illuminate\Foundation\Configuration\Exceptions;';
        $lines[] = 'use Illuminate\Foundation\Configuration\Middleware;';
        $lines[] = '';
        $lines[] = 'return Application::configure(basePath: dirname(__DIR__))';
        $lines[] = '    ->withRouting(';
        $lines[] = "        web: __DIR__.'/../routes/web.php',";
        $lines[] = "        commands: __DIR__.'/../routes/console.php',";
        $lines[] = "        health: '/up',";
        $lines[] = '    )';
        $lines[] = '    ->withMiddleware(function (Middleware $middleware) {';
        $lines[] = $middlewareBody;
        $lines[] = '    })';
        $lines[] = '    ->withExceptions(function (Exceptions $exceptions) {';
        $lines[] = '        //';
        $lines[] = '    })->create();';
        $lines[] = '';

        return implode("\n", $lines);
    }

    /**
     * Build the middleware callback body.
     *
     * @param array<string> $customGlobal
     * @param array<string> $customWeb
     * @param array<string> $customApi
     * @param array<string, string> $customAliases
     * @param array<string, array<string>> $customGroups
     */
    private function buildMiddlewareBody(
        array $customGlobal,
        array $customWeb,
        array $customApi,
        array $customAliases,
        array $customGroups,
    ): string {
        $bodyLines = [];

        if (empty($customGlobal) && empty($customWeb) && empty($customApi) && empty($customAliases) && empty($customGroups)) {
            return '        //';
        }

        if (! empty($customGlobal)) {
            $classList = $this->formatClassList($customGlobal);
            $bodyLines[] = '        $middleware->append(' . $classList . ');';
        }

        if (! empty($customWeb)) {
            $classList = $this->formatClassList($customWeb);
            $bodyLines[] = '        $middleware->web(append: ' . $classList . ');';
        }

        if (! empty($customApi)) {
            $classList = $this->formatClassList($customApi);
            $bodyLines[] = '        $middleware->api(append: ' . $classList . ');';
        }

        foreach ($customGroups as $groupName => $groupMiddleware) {
            if (! empty($groupMiddleware)) {
                $classList = $this->formatClassList($groupMiddleware);
                $bodyLines[] = '        $middleware->group(\'' . $groupName . '\', ' . $classList . ');';
            }
        }

        if (! empty($customAliases)) {
            $aliasEntries = [];
            foreach ($customAliases as $name => $class) {
                $aliasEntries[] = "            '{$name}' => \\{$class}::class,";
            }
            $bodyLines[] = '        $middleware->alias([';
            $bodyLines = array_merge($bodyLines, $aliasEntries);
            $bodyLines[] = '        ]);';
        }

        return implode("\n", $bodyLines);
    }

    /**
     * Format a list of classes for code generation.
     *
     * @param array<string> $classes
     */
    private function formatClassList(array $classes): string
    {
        if (count($classes) === 1) {
            return '[\\' . $classes[0] . '::class]';
        }

        $items = array_map(
            fn (string $class): string => '            \\' . $class . '::class,',
            $classes,
        );

        return "[\n" . implode("\n", $items) . "\n        ]";
    }

    /**
     * Generate a human-readable diff summary.
     */
    private function generateDiff(string $oldBootstrap, string $newBootstrap, string $kernelContent): string
    {
        $lines = [];
        $lines[] = '--- bootstrap/app.php (old L10 style)';
        $lines[] = '+++ bootstrap/app.php (new L11 style)';
        $lines[] = '';
        $lines[] = '- Removed: app/Http/Kernel.php';
        $lines[] = '+ Generated: bootstrap/app.php (L11 Application::configure pattern)';
        $lines[] = '';

        if ($oldBootstrap !== '') {
            $lines[] = '  Old bootstrap/app.php replaced with L11 style.';
        } else {
            $lines[] = '  New bootstrap/app.php created (L11 style).';
        }

        return implode("\n", $lines);
    }

    private function failResult(string $error): StepResult
    {
        return new StepResult(
            stepId: $this->id(),
            category: StepCategory::Transformation,
            success: false,
            description: 'Failed to migrate HTTP Kernel to bootstrap/app.php',
            rollbackData: new RollbackData('none'),
            error: $error,
        );
    }
}
