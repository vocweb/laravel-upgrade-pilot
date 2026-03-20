<?php

declare(strict_types=1);

namespace vocweb\UpgradePilot\Assistant\Transformers;

use vocweb\UpgradePilot\Assistant\Contracts\TransformerInterface;
use vocweb\UpgradePilot\Assistant\DTOs\RollbackData;
use vocweb\UpgradePilot\Assistant\DTOs\StepCategory;
use vocweb\UpgradePilot\Assistant\DTOs\StepResult;
use vocweb\UpgradePilot\Assistant\DTOs\VerificationResult;

final class ExceptionHandlerTransformer implements TransformerInterface
{
    public function id(): string
    {
        return 'exception-handler-to-bootstrap';
    }

    public function description(): string
    {
        return 'Migrate Exception Handler to bootstrap/app.php withExceptions block';
    }

    public function upgradeStep(): string
    {
        return '10-to-11';
    }

    public function applicable(string $basePath): bool
    {
        return file_exists($basePath . '/app/Exceptions/Handler.php');
    }

    public function execute(string $basePath): StepResult
    {
        $handlerPath = $basePath . '/app/Exceptions/Handler.php';
        $bootstrapPath = $basePath . '/bootstrap/app.php';

        try {
            $handlerContent = file_get_contents($handlerPath);

            if ($handlerContent === false) {
                return $this->failResult('Could not read Handler.php');
            }

            $dontFlash = $this->extractArrayProperty($handlerContent, 'dontFlash');
            $dontReport = $this->extractArrayProperty($handlerContent, 'dontReport');
            $registerBody = $this->extractMethodBody($handlerContent, 'register');

            $oldBootstrap = file_exists($bootstrapPath) ? (string) file_get_contents($bootstrapPath) : '';

            // Build the exceptions body
            $exceptionsBody = $this->buildExceptionsBody($dontFlash, $dontReport, $registerBody);

            // Update bootstrap/app.php
            $this->updateBootstrapExceptions($bootstrapPath, $oldBootstrap, $exceptionsBody);

            // Delete Handler.php
            unlink($handlerPath);

            // Clean up empty directory
            $exceptionsDir = dirname($handlerPath);
            if (is_dir($exceptionsDir) && $this->isDirectoryEmpty($exceptionsDir)) {
                rmdir($exceptionsDir);
            }

            $newBootstrap = file_exists($bootstrapPath) ? (string) file_get_contents($bootstrapPath) : '';
            $diff = $this->generateDiff($oldBootstrap, $newBootstrap);

            return new StepResult(
                stepId: $this->id(),
                category: StepCategory::Transformation,
                success: true,
                description: 'Migrated Exception Handler to bootstrap/app.php',
                rollbackData: new RollbackData('file_backup'),
                filesModified: ['app/Exceptions/Handler.php', 'bootstrap/app.php'],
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

        $handlerPath = $basePath . '/app/Exceptions/Handler.php';
        $bootstrapPath = $basePath . '/bootstrap/app.php';

        // Check: Handler.php removed
        if (! file_exists($handlerPath)) {
            $checks[] = 'app/Exceptions/Handler.php removed';
        } else {
            $checks[] = 'FAIL: app/Exceptions/Handler.php still exists';
            $passed = false;
        }

        // Check: bootstrap/app.php exists and has withExceptions
        if (file_exists($bootstrapPath)) {
            $content = (string) file_get_contents($bootstrapPath);

            if (str_contains($content, 'withExceptions')) {
                $checks[] = 'bootstrap/app.php contains withExceptions block';
            } else {
                $checks[] = 'FAIL: bootstrap/app.php missing withExceptions block';
                $passed = false;
            }

            // Syntax check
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
        } else {
            $checks[] = 'FAIL: bootstrap/app.php missing';
            $passed = false;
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
     * Extract a simple array property values as raw strings.
     *
     * @return array<string>
     */
    private function extractArrayProperty(string $content, string $property): array
    {
        $pattern = '/protected\s+\$' . preg_quote($property, '/') . '\s*=\s*\[(.*?)\];/s';

        if (! preg_match($pattern, $content, $matches)) {
            return [];
        }

        $body = $matches[1];
        $values = [];

        if (preg_match_all("/['\"]([^'\"]+)['\"]/", $body, $valueMatches)) {
            $values = $valueMatches[1];
        }

        return $values;
    }

    /**
     * Extract the body of a method using brace matching.
     */
    private function extractMethodBody(string $content, string $methodName): string
    {
        $pattern = '/(?:protected|public|private)\s+function\s+' . preg_quote($methodName, '/') . '\s*\([^)]*\)[^{]*\{/s';

        if (! preg_match($pattern, $content, $matches, PREG_OFFSET_CAPTURE)) {
            return '';
        }

        $openBracePos = $matches[0][1] + strlen($matches[0][0]) - 1;
        $body = $this->extractBracedBlock($content, $openBracePos);

        return trim($body);
    }

    /**
     * Extract content between matching braces starting at the given position.
     */
    private function extractBracedBlock(string $content, int $openBracePos): string
    {
        $depth = 0;
        $len = strlen($content);
        $start = $openBracePos + 1;

        for ($i = $openBracePos; $i < $len; $i++) {
            $char = $content[$i];

            if ($char === '{') {
                $depth++;
            } elseif ($char === '}') {
                $depth--;
                if ($depth === 0) {
                    return substr($content, $start, $i - $start);
                }
            }
        }

        return substr($content, $start);
    }

    /**
     * Build the withExceptions callback body.
     *
     * @param array<string> $dontFlash
     * @param array<string> $dontReport
     */
    private function buildExceptionsBody(array $dontFlash, array $dontReport, string $registerBody): string
    {
        $lines = [];

        if (! empty($dontFlash)) {
            $items = array_map(fn (string $v): string => "            '{$v}',", $dontFlash);
            $lines[] = '        $exceptions->dontFlash([';
            $lines = array_merge($lines, $items);
            $lines[] = '        ]);';
        }

        if (! empty($dontReport)) {
            $items = array_map(fn (string $v): string => "            \\{$v}::class,", $dontReport);
            $lines[] = '        $exceptions->dontReport([';
            $lines = array_merge($lines, $items);
            $lines[] = '        ]);';
        }

        if ($registerBody !== '') {
            // Transform $this-> calls to $exceptions-> for bootstrap context
            $transformedBody = str_replace('$this->', '$exceptions->', $registerBody);

            // Re-indent preserving relative indentation
            $bodyLines = explode("\n", $transformedBody);
            // Find the minimum indentation level
            $minIndent = PHP_INT_MAX;
            foreach ($bodyLines as $line) {
                if (trim($line) === '') {
                    continue;
                }
                $stripped = ltrim($line);
                $indent = strlen($line) - strlen($stripped);
                $minIndent = min($minIndent, $indent);
            }
            if ($minIndent === PHP_INT_MAX) {
                $minIndent = 0;
            }

            foreach ($bodyLines as $line) {
                if (trim($line) === '') {
                    continue;
                }
                // Remove base indentation and add target indentation
                $dedented = $minIndent > 0 ? substr($line, $minIndent) : $line;
                $lines[] = '        ' . ltrim((string) $dedented, "\r");
            }
        }

        if (empty($lines)) {
            return '        //';
        }

        return implode("\n", $lines);
    }

    /**
     * Update the withExceptions block in bootstrap/app.php.
     */
    private function updateBootstrapExceptions(string $bootstrapPath, string $content, string $exceptionsBody): void
    {
        if ($content !== '' && preg_match('/->withExceptions\(function\s*\(([^)]*)\)\s*\{/s', $content, $matches, PREG_OFFSET_CAPTURE)) {
            // Use brace matching to find the full block
            $paramName = $matches[1][0];
            $openBracePos = $matches[0][1] + strlen($matches[0][0]) - 1;
            $blockEnd = $this->findMatchingBrace($content, $openBracePos);

            if ($blockEnd !== null) {
                // Find the closing `)` after the `}`
                $closingParen = strpos($content, ')', $blockEnd + 1);
                if ($closingParen === false) {
                    $closingParen = $blockEnd + 1;
                }

                $before = substr($content, 0, (int) $matches[0][1]);
                $after = substr($content, $closingParen + 1);

                $newBlock = "->withExceptions(function ({$paramName}) {\n"
                    . $exceptionsBody . "\n"
                    . '    })';

                $newContent = $before . $newBlock . $after;
                file_put_contents($bootstrapPath, $newContent);
            }
        } elseif ($content !== '' && str_contains($content, '->create()')) {
            // Insert before ->create()
            $block = "    ->withExceptions(function (\\Illuminate\\Foundation\\Configuration\\Exceptions \$exceptions) {\n"
                . $exceptionsBody . "\n"
                . '    })';
            $newContent = str_replace('->create()', $block . "\n    ->create()", $content);
            file_put_contents($bootstrapPath, $newContent);
        } else {
            // Generate minimal bootstrap/app.php
            $bootstrapDir = dirname($bootstrapPath);
            if (! is_dir($bootstrapDir)) {
                mkdir($bootstrapDir, 0755, true);
            }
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
            $lines[] = '        //';
            $lines[] = '    })';
            $lines[] = '    ->withExceptions(function (Exceptions $exceptions) {';
            $lines[] = $exceptionsBody;
            $lines[] = '    })->create();';
            $lines[] = '';
            file_put_contents($bootstrapPath, implode("\n", $lines));
        }
    }

    /**
     * Find the position of the matching closing brace.
     */
    private function findMatchingBrace(string $content, int $openBracePos): ?int
    {
        $depth = 0;
        $len = strlen($content);

        for ($i = $openBracePos; $i < $len; $i++) {
            if ($content[$i] === '{') {
                $depth++;
            } elseif ($content[$i] === '}') {
                $depth--;
                if ($depth === 0) {
                    return $i;
                }
            }
        }

        return null;
    }

    private function isDirectoryEmpty(string $dir): bool
    {
        $items = scandir($dir);

        return $items !== false && count($items) <= 2;
    }

    private function generateDiff(string $oldBootstrap, string $newBootstrap): string
    {
        $lines = [];
        $lines[] = '--- app/Exceptions/Handler.php (removed)';
        $lines[] = '+++ bootstrap/app.php (updated with exceptions)';
        $lines[] = '';
        $lines[] = '- Removed: app/Exceptions/Handler.php';
        $lines[] = '+ Updated: bootstrap/app.php withExceptions block';

        return implode("\n", $lines);
    }

    private function failResult(string $error): StepResult
    {
        return new StepResult(
            stepId: $this->id(),
            category: StepCategory::Transformation,
            success: false,
            description: 'Failed to migrate Exception Handler',
            rollbackData: new RollbackData('none'),
            error: $error,
        );
    }
}
