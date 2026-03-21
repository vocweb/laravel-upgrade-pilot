<?php

declare(strict_types=1);

namespace vocweb\UpgradePilot\Assistant\Steps;

use vocweb\UpgradePilot\Assistant\Contracts\UpgradeStepInterface;
use vocweb\UpgradePilot\Assistant\DTOs\RollbackData;
use vocweb\UpgradePilot\Assistant\DTOs\StepCategory;
use vocweb\UpgradePilot\Assistant\DTOs\StepResult;
use vocweb\UpgradePilot\Assistant\DTOs\VerificationResult;
use vocweb\UpgradePilot\Fixer\FixerEngine;

class SimpleFixStep implements UpgradeStepInterface
{
    private function __construct(
        private readonly array $changeData,
    ) {}

    public static function fromBreakingChange(array $change): self
    {
        return new self($change);
    }

    public function id(): string
    {
        return $this->changeData['id'] ?? 'unknown';
    }

    public function title(): string
    {
        return $this->changeData['title'] ?? '';
    }

    public function description(): string
    {
        return $this->changeData['description'] ?? '';
    }

    public function severity(): string
    {
        return $this->changeData['severity'] ?? 'medium';
    }

    public function category(): StepCategory
    {
        return StepCategory::SimpleFix;
    }

    public function estimatedEffort(): string
    {
        return '< 1 min';
    }

    public function execute(string $basePath): StepResult
    {
        $engine = new FixerEngine();
        $results = $engine->apply(collect([$this->changeData]), $basePath);

        if ($results->isEmpty()) {
            return new StepResult(
                stepId: $this->id(),
                category: StepCategory::SimpleFix,
                success: false,
                description: 'No fixer could handle this change.',
                rollbackData: new RollbackData('none', []),
                error: 'No applicable fixer found for this auto_fix configuration.',
            );
        }

        $fixResult = $results->first();

        return new StepResult(
            stepId: $this->id(),
            category: StepCategory::SimpleFix,
            success: $fixResult->applied,
            description: $fixResult->description,
            rollbackData: new RollbackData('none', []),
            filesModified: $fixResult->filesModified,
            diff: $fixResult->diff,
            error: $fixResult->error,
        );
    }

    public function verify(string $basePath): VerificationResult
    {
        $matchedFiles = $this->changeData['matched_files'] ?? [];
        $filePaths = array_map(
            fn (array $entry): string => $entry['file'] ?? '',
            $matchedFiles,
        );
        $phpFiles = array_filter($filePaths, fn (string $file): bool => str_ends_with($file, '.php'));

        $checks = [];
        $errors = [];

        foreach ($phpFiles as $file) {
            $fullPath = $basePath . '/' . $file;
            if (! file_exists($fullPath)) {
                continue;
            }

            $output = [];
            $exitCode = 0;
            exec(sprintf('php -l %s 2>&1', escapeshellarg($fullPath)), $output, $exitCode);

            if ($exitCode === 0) {
                $checks[] = "Syntax valid: {$file}";
            } else {
                $errors[] = "Syntax error in {$file}: " . implode(' ', $output);
            }
        }

        if (! empty($errors)) {
            return new VerificationResult(
                stepId: $this->id(),
                passed: false,
                checks: $checks,
                error: implode("\n", $errors),
            );
        }

        return new VerificationResult(
            stepId: $this->id(),
            passed: true,
            checks: $checks,
        );
    }

    public function rollback(string $basePath, RollbackData $data): bool
    {
        return false;
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id(),
            'title' => $this->title(),
            'severity' => $this->severity(),
            'category' => $this->category()->value,
            'estimated_effort' => $this->estimatedEffort(),
            'change_data' => $this->changeData,
        ];
    }
}
