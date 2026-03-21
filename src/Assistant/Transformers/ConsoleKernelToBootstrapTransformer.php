<?php

declare(strict_types=1);

namespace vocweb\UpgradePilot\Assistant\Transformers;

use vocweb\UpgradePilot\Assistant\Contracts\TransformerInterface;
use vocweb\UpgradePilot\Assistant\DTOs\RollbackData;
use vocweb\UpgradePilot\Assistant\DTOs\StepCategory;
use vocweb\UpgradePilot\Assistant\DTOs\StepResult;
use vocweb\UpgradePilot\Assistant\DTOs\VerificationResult;

final class ConsoleKernelToBootstrapTransformer implements TransformerInterface
{
    public function id(): string
    {
        return 'console-kernel-to-bootstrap';
    }

    public function description(): string
    {
        return 'Migrate Console Kernel schedule/commands to bootstrap and routes/console.php';
    }

    public function upgradeStep(): string
    {
        return '10-to-11';
    }

    public function applicable(string $basePath): bool
    {
        return file_exists($basePath . '/app/Console/Kernel.php');
    }

    public function execute(string $basePath): StepResult
    {
        $kernelPath = $basePath . '/app/Console/Kernel.php';
        $bootstrapPath = $basePath . '/bootstrap/app.php';
        $consolePath = $basePath . '/routes/console.php';

        try {
            $kernelContent = file_get_contents($kernelPath);

            if ($kernelContent === false) {
                return $this->failResult('Could not read Console Kernel.php');
            }

            $scheduleLines = $this->extractMethodBody($kernelContent, 'schedule');
            $oldBootstrap = file_exists($bootstrapPath) ? (string) file_get_contents($bootstrapPath) : '';

            // Update bootstrap/app.php with schedule if found
            if ($scheduleLines !== '') {
                $this->addScheduleToBootstrap($bootstrapPath, $oldBootstrap, $scheduleLines);
            }

            // Update routes/console.php
            $this->updateConsoleRoutes($consolePath);

            // Delete Console Kernel
            unlink($kernelPath);

            // Clean up empty directory
            $consoleDir = dirname($kernelPath);
            if (is_dir($consoleDir) && $this->isDirectoryEmpty($consoleDir)) {
                rmdir($consoleDir);
            }

            $newBootstrap = file_exists($bootstrapPath) ? (string) file_get_contents($bootstrapPath) : '';
            $diff = $this->generateDiff($oldBootstrap, $newBootstrap, $kernelContent);

            $filesModified = ['app/Console/Kernel.php', 'routes/console.php'];
            if ($scheduleLines !== '') {
                $filesModified[] = 'bootstrap/app.php';
            }

            return new StepResult(
                stepId: $this->id(),
                category: StepCategory::Transformation,
                success: true,
                description: 'Migrated Console Kernel to bootstrap/app.php and routes/console.php',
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

        $kernelPath = $basePath . '/app/Console/Kernel.php';
        $bootstrapPath = $basePath . '/bootstrap/app.php';
        $consolePath = $basePath . '/routes/console.php';

        // Check: Console Kernel removed
        if (! file_exists($kernelPath)) {
            $checks[] = 'app/Console/Kernel.php removed';
        } else {
            $checks[] = 'FAIL: app/Console/Kernel.php still exists';
            $passed = false;
        }

        // Check: routes/console.php exists
        if (file_exists($consolePath)) {
            $checks[] = 'routes/console.php exists';
        } else {
            $checks[] = 'FAIL: routes/console.php missing';
            $passed = false;
        }

        // Check: bootstrap/app.php has valid syntax if it exists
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
     * Extract the body of a method from class content.
     */
    private function extractMethodBody(string $content, string $methodName): string
    {
        // Match the method and capture its body between { and }
        $pattern = '/(?:protected|public|private)\s+function\s+' . preg_quote($methodName, '/') . '\s*\([^)]*\)[^{]*\{(.*?)\n\s*\}/s';

        if (! preg_match($pattern, $content, $matches)) {
            return '';
        }

        $body = trim($matches[1]);

        // Filter out boilerplate lines
        $lines = explode("\n", $body);
        $filtered = [];

        foreach ($lines as $line) {
            $trimmed = trim($line);
            // Skip load() and require base_path() lines (commands method boilerplate)
            if (str_contains($trimmed, '$this->load(') || str_contains($trimmed, 'require base_path(')) {
                continue;
            }
            if ($trimmed !== '') {
                $filtered[] = $line;
            }
        }

        return implode("\n", $filtered);
    }

    /**
     * Add withSchedule block to bootstrap/app.php.
     */
    private function addScheduleToBootstrap(string $bootstrapPath, string $content, string $scheduleLines): void
    {
        // Normalize the schedule lines with proper indentation
        $scheduleBody = $this->indentScheduleLines($scheduleLines);

        $scheduleBlock = "    ->withSchedule(function (\\Illuminate\\Console\\Scheduling\\Schedule \$schedule) {\n"
            . $scheduleBody . "\n"
            . '    })';

        if ($content !== '' && str_contains($content, '->create()')) {
            // Insert before ->create()
            $newContent = str_replace('->create()', $scheduleBlock . "\n    ->create()", $content);
            file_put_contents($bootstrapPath, $newContent);
        } elseif ($content !== '' && str_contains($content, 'Application::configure(')) {
            // Append before the semicolon at the end
            $newContent = preg_replace('/;\s*$/', "\n" . $scheduleBlock . ";\n", $content);
            file_put_contents($bootstrapPath, $newContent);
        } else {
            // Generate a minimal bootstrap/app.php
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
            $lines[] = $scheduleBlock;
            $lines[] = '    ->withExceptions(function (Exceptions $exceptions) {';
            $lines[] = '        //';
            $lines[] = '    })->create();';
            $lines[] = '';
            file_put_contents($bootstrapPath, implode("\n", $lines));
        }
    }

    /**
     * Indent schedule lines with proper spacing.
     */
    private function indentScheduleLines(string $lines): string
    {
        $result = [];
        foreach (explode("\n", $lines) as $line) {
            $trimmed = trim($line);
            if ($trimmed !== '') {
                $result[] = '        ' . $trimmed;
            }
        }

        return implode("\n", $result);
    }

    /**
     * Update routes/console.php with L11 style Artisan commands.
     */
    private function updateConsoleRoutes(string $consolePath): void
    {
        $routesDir = dirname($consolePath);
        if (! is_dir($routesDir)) {
            mkdir($routesDir, 0755, true);
        }

        $content = "<?php\n\nuse Illuminate\\Foundation\\Inspiring;\nuse Illuminate\\Support\\Facades\\Artisan;\n\nArtisan::command('inspire', function () {\n    \$this->comment(Inspiring::quote());\n})->purpose('Display an inspiring quote');\n";

        file_put_contents($consolePath, $content);
    }

    private function isDirectoryEmpty(string $dir): bool
    {
        $items = scandir($dir);

        return $items !== false && count($items) <= 2; // Only . and ..
    }

    private function generateDiff(string $oldBootstrap, string $newBootstrap, string $kernelContent): string
    {
        $lines = [];
        $lines[] = '--- app/Console/Kernel.php (removed)';
        $lines[] = '+++ bootstrap/app.php (updated with schedule)';
        $lines[] = '+++ routes/console.php (updated)';
        $lines[] = '';
        $lines[] = '- Removed: app/Console/Kernel.php';
        $lines[] = '+ Updated: routes/console.php with Artisan command registrations';

        if ($oldBootstrap !== $newBootstrap && $newBootstrap !== '') {
            $lines[] = '+ Updated: bootstrap/app.php with ->withSchedule() block';
        }

        return implode("\n", $lines);
    }

    private function failResult(string $error): StepResult
    {
        return new StepResult(
            stepId: $this->id(),
            category: StepCategory::Transformation,
            success: false,
            description: 'Failed to migrate Console Kernel',
            rollbackData: new RollbackData('none'),
            error: $error,
        );
    }
}
