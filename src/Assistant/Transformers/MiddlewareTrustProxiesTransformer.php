<?php

declare(strict_types=1);

namespace vocweb\UpgradePilot\Assistant\Transformers;

use vocweb\UpgradePilot\Assistant\Contracts\TransformerInterface;
use vocweb\UpgradePilot\Assistant\DTOs\RollbackData;
use vocweb\UpgradePilot\Assistant\DTOs\StepCategory;
use vocweb\UpgradePilot\Assistant\DTOs\StepResult;
use vocweb\UpgradePilot\Assistant\DTOs\VerificationResult;

final class MiddlewareTrustProxiesTransformer implements TransformerInterface
{
    public function id(): string
    {
        return 'middleware-trust-proxies';
    }

    public function description(): string
    {
        return 'Migrate TrustProxies middleware to bootstrap/app.php configuration';
    }

    public function upgradeStep(): string
    {
        return '10-to-11';
    }

    public function applicable(string $basePath): bool
    {
        return file_exists($basePath . '/app/Http/Middleware/TrustProxies.php');
    }

    public function execute(string $basePath): StepResult
    {
        $middlewarePath = $basePath . '/app/Http/Middleware/TrustProxies.php';
        $bootstrapPath = $basePath . '/bootstrap/app.php';

        try {
            $middlewareContent = file_get_contents($middlewarePath);

            if ($middlewareContent === false) {
                return $this->failResult('Could not read TrustProxies.php');
            }

            $proxies = $this->extractProxiesValue($middlewareContent);
            $headers = $this->extractHeadersValue($middlewareContent);
            $isCustomized = $this->isCustomized($proxies, $headers);

            $oldBootstrap = file_exists($bootstrapPath) ? (string) file_get_contents($bootstrapPath) : '';

            // If customized, add trust proxy config to bootstrap/app.php
            if ($isCustomized) {
                $this->addTrustProxiesToBootstrap($bootstrapPath, $oldBootstrap, $proxies, $headers);
            }

            // Delete TrustProxies.php
            unlink($middlewarePath);

            $newBootstrap = file_exists($bootstrapPath) ? (string) file_get_contents($bootstrapPath) : '';
            $diff = $this->generateDiff($isCustomized);

            $filesModified = ['app/Http/Middleware/TrustProxies.php'];
            if ($isCustomized) {
                $filesModified[] = 'bootstrap/app.php';
            }

            return new StepResult(
                stepId: $this->id(),
                category: StepCategory::Transformation,
                success: true,
                description: 'Removed TrustProxies middleware' . ($isCustomized ? ' and migrated config to bootstrap/app.php' : ''),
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

        $middlewarePath = $basePath . '/app/Http/Middleware/TrustProxies.php';

        // Check: TrustProxies.php removed
        if (! file_exists($middlewarePath)) {
            $checks[] = 'app/Http/Middleware/TrustProxies.php removed';
        } else {
            $checks[] = 'FAIL: app/Http/Middleware/TrustProxies.php still exists';
            $passed = false;
        }

        // Check: bootstrap/app.php syntax (if it exists)
        $bootstrapPath = $basePath . '/bootstrap/app.php';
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
     * Extract the $proxies property value.
     */
    private function extractProxiesValue(string $content): string
    {
        // Match: protected $proxies = '...' or protected $proxies = [...] or protected $proxies;
        if (preg_match("/protected\s+\\\$proxies\s*=\s*'([^']*)'/", $content, $matches)) {
            return $matches[1];
        }

        if (preg_match('/protected\s+\$proxies\s*=\s*\[(.*?)\]/s', $content, $matches)) {
            return '[' . $matches[1] . ']';
        }

        if (preg_match('/protected\s+\$proxies\s*=\s*(\*)/s', $content, $matches)) {
            return '*';
        }

        return '';
    }

    /**
     * Extract the $headers property value as a raw string.
     */
    private function extractHeadersValue(string $content): string
    {
        if (preg_match('/protected\s+\$headers\s*=\s*(.*?);/s', $content, $matches)) {
            return trim($matches[1]);
        }

        return '';
    }

    /**
     * Determine if the TrustProxies middleware has customized values.
     */
    private function isCustomized(string $proxies, string $headers): bool
    {
        // If proxies are set to something specific, it's customized
        if ($proxies !== '' && $proxies !== '*') {
            return true;
        }

        // If proxies are set to *, it's customized
        if ($proxies === '*') {
            return true;
        }

        return false;
    }

    /**
     * Add trustProxies configuration to bootstrap/app.php middleware block.
     */
    private function addTrustProxiesToBootstrap(
        string $bootstrapPath,
        string $content,
        string $proxies,
        string $headers,
    ): void {
        $trustProxiesCall = $this->buildTrustProxiesCall($proxies, $headers);

        if ($content !== '' && preg_match('/->withMiddleware\(function\s*\(([^)]*)\)\s*\{(.*?)\}\)/s', $content, $matches)) {
            $paramName = trim($matches[1]);
            $existingBody = trim($matches[2]);

            // Extract the variable name from the parameter
            if (preg_match('/\$(\w+)/', $paramName, $varMatch)) {
                $varName = '$' . $varMatch[1];
            } else {
                $varName = '$middleware';
            }

            $newBody = '';
            if ($existingBody === '//' || $existingBody === '') {
                $newBody = '        ' . $varName . '->' . $trustProxiesCall . ';';
            } else {
                $newBody = '        ' . $existingBody . "\n        " . $varName . '->' . $trustProxiesCall . ';';
            }

            $newContent = preg_replace(
                '/->withMiddleware\(function\s*\([^)]*\)\s*\{.*?\}\)/s',
                "->withMiddleware(function ({$paramName}) {\n{$newBody}\n    })",
                $content,
            );

            file_put_contents($bootstrapPath, $newContent);
        } elseif ($content !== '' && str_contains($content, '->create()')) {
            $block = "    ->withMiddleware(function (\\Illuminate\\Foundation\\Configuration\\Middleware \$middleware) {\n"
                . '        $middleware->' . $trustProxiesCall . ";\n"
                . '    })';
            $newContent = str_replace('->create()', $block . "\n    ->create()", $content);
            file_put_contents($bootstrapPath, $newContent);
        }
    }

    /**
     * Build the trustProxies method call.
     */
    private function buildTrustProxiesCall(string $proxies, string $headers): string
    {
        $args = [];

        if ($proxies !== '') {
            if ($proxies === '*') {
                $args[] = "at: '*'";
            } elseif (str_starts_with($proxies, '[')) {
                $args[] = 'at: ' . $proxies;
            } else {
                $args[] = "at: '{$proxies}'";
            }
        }

        if ($headers !== '' && ! str_contains($headers, 'HEADER_X_FORWARDED')) {
            $args[] = 'headers: ' . $headers;
        }

        return 'trustProxies(' . implode(', ', $args) . ')';
    }

    private function generateDiff(bool $isCustomized): string
    {
        $lines = [];
        $lines[] = '--- app/Http/Middleware/TrustProxies.php (removed)';

        if ($isCustomized) {
            $lines[] = '+++ bootstrap/app.php (updated with trustProxies config)';
        }

        $lines[] = '';
        $lines[] = '- Removed: app/Http/Middleware/TrustProxies.php';

        if ($isCustomized) {
            $lines[] = '+ Updated: bootstrap/app.php withMiddleware block';
        }

        return implode("\n", $lines);
    }

    private function failResult(string $error): StepResult
    {
        return new StepResult(
            stepId: $this->id(),
            category: StepCategory::Transformation,
            success: false,
            description: 'Failed to migrate TrustProxies middleware',
            rollbackData: new RollbackData('none'),
            error: $error,
        );
    }
}
