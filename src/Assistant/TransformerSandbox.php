<?php

declare(strict_types=1);

namespace vocweb\UpgradePilot\Assistant;

use vocweb\UpgradePilot\Assistant\Contracts\TransformerInterface;
use vocweb\UpgradePilot\Assistant\DTOs\RollbackData;
use vocweb\UpgradePilot\Assistant\DTOs\StepCategory;
use vocweb\UpgradePilot\Assistant\DTOs\StepResult;
use vocweb\UpgradePilot\Assistant\Rollback\RollbackManager;

final class TransformerSandbox
{
    public function execute(TransformerInterface $transformer, string $basePath, RollbackManager $rollback): StepResult
    {
        $snapshot = $rollback->snapshot($transformer->id());

        try {
            $result = $transformer->execute($basePath);

            if (! $result->success) {
                $rollback->rollback($snapshot);

                return new StepResult(
                    stepId: $transformer->id(),
                    category: StepCategory::Transformation,
                    success: false,
                    description: $result->description,
                    rollbackData: $snapshot,
                    error: $result->error,
                );
            }

            $verification = $transformer->verify($basePath);

            if (! $verification->passed) {
                $rollback->rollback($snapshot);

                return new StepResult(
                    stepId: $transformer->id(),
                    category: StepCategory::Transformation,
                    success: false,
                    description: $result->description,
                    rollbackData: $snapshot,
                    error: 'Verification failed: ' . ($verification->error ?? 'unknown error'),
                );
            }

            return new StepResult(
                stepId: $transformer->id(),
                category: StepCategory::Transformation,
                success: true,
                description: $result->description,
                rollbackData: $snapshot,
                filesModified: $result->filesModified,
                diff: $result->diff,
            );
        } catch (\Throwable $e) {
            $rollback->rollback($snapshot);

            return new StepResult(
                stepId: $transformer->id(),
                category: StepCategory::Transformation,
                success: false,
                description: 'Transformer execution failed',
                rollbackData: $snapshot,
                error: $e->getMessage(),
            );
        }
    }
}
