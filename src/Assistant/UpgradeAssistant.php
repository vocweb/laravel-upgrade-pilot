<?php

declare(strict_types=1);

namespace vocweb\UpgradePilot\Assistant;

use vocweb\UpgradePilot\Analysis\AnalysisResult;
use vocweb\UpgradePilot\Assistant\Contracts\UpgradeStepInterface;
use vocweb\UpgradePilot\Assistant\DTOs\RollbackData;
use vocweb\UpgradePilot\Assistant\DTOs\SessionStatus;
use vocweb\UpgradePilot\Assistant\DTOs\StepResult;
use vocweb\UpgradePilot\Assistant\DTOs\UpgradeSession;
use vocweb\UpgradePilot\Assistant\Rollback\RollbackManager;
use vocweb\UpgradePilot\Assistant\Steps\ManualStep;
use vocweb\UpgradePilot\Assistant\Steps\SimpleFixStep;
use vocweb\UpgradePilot\Assistant\Steps\TransformerStep;

class UpgradeAssistant
{
    public function __construct(
        private readonly SessionManager $sessionManager,
        private readonly PlanBuilder $planBuilder,
        private readonly TransformerSandbox $transformerSandbox,
    ) {}

    /**
     * Start new upgrade session: analyze -> build plan -> create session.
     */
    public function start(AnalysisResult $analysisResult, string $basePath): UpgradeSession
    {
        $plan = $this->planBuilder->build($analysisResult, $basePath);

        $session = $this->sessionManager->create($basePath, $plan);
        $session->status = SessionStatus::InProgress;
        $this->sessionManager->save($session);

        return $session;
    }

    /**
     * Resume existing session from disk.
     */
    public function resume(string $basePath): ?UpgradeSession
    {
        return $this->sessionManager->load($basePath);
    }

    /**
     * Execute the next pending step in the session.
     */
    public function executeNext(UpgradeSession $session): ?StepResult
    {
        $nextStep = $this->findNextPendingStep($session);

        if ($nextStep === null) {
            $this->markCompleteIfDone($session);
            $this->sessionManager->save($session);

            return null;
        }

        return $this->executeStep($session, $nextStep->id());
    }

    /**
     * Execute a specific step by ID.
     */
    public function executeStep(UpgradeSession $session, string $stepId): StepResult
    {
        $step = $this->findStepById($session, $stepId);

        if ($step === null) {
            $result = new StepResult(
                stepId: $stepId,
                category: DTOs\StepCategory::Manual,
                success: false,
                description: 'Step not found.',
                rollbackData: new RollbackData('none', []),
                error: "Step \"{$stepId}\" not found in upgrade plan.",
            );
            $session->markStepFailed($stepId, $result->error ?? 'Step not found');
            $this->sessionManager->save($session);

            return $result;
        }

        $rollbackManager = new RollbackManager($session->basePath);

        try {
            if ($step instanceof TransformerStep) {
                $result = $this->executeTransformerStep($step, $session, $rollbackManager);
            } elseif ($step instanceof SimpleFixStep) {
                $result = $this->executeSimpleFixStep($step, $session, $rollbackManager);
            } elseif ($step instanceof ManualStep) {
                $result = $this->executeManualStep($step, $session);
            } else {
                $result = $step->execute($session->basePath);
            }
        } catch (\Throwable $e) {
            $result = new StepResult(
                stepId: $stepId,
                category: $step->category(),
                success: false,
                description: 'Step execution failed with an exception.',
                rollbackData: new RollbackData('none', []),
                error: $e->getMessage(),
            );
        }

        if ($result->success) {
            $session->markStepCompleted($stepId, $result->rollbackData->toArray());
        } else {
            $session->markStepFailed($stepId, $result->error ?? 'Unknown error');
        }

        $this->markCompleteIfDone($session);
        $this->sessionManager->save($session);

        return $result;
    }

    /**
     * Skip a step.
     */
    public function skip(UpgradeSession $session, string $stepId): void
    {
        $session->markStepSkipped($stepId);
        $this->markCompleteIfDone($session);
        $this->sessionManager->save($session);
    }

    /**
     * Rollback a specific step.
     */
    public function rollbackStep(UpgradeSession $session, string $stepId): bool
    {
        $step = $this->findStepById($session, $stepId);
        $rollbackDataArray = $session->getStepRollbackData($stepId);

        if ($rollbackDataArray === null) {
            return false;
        }

        $rollbackData = RollbackData::fromArray($rollbackDataArray);

        // Try step's own rollback first
        if ($step !== null) {
            $step->rollback($session->basePath, $rollbackData);
        }

        // Then use RollbackManager to restore file state
        $rollbackManager = new RollbackManager($session->basePath);
        $result = $rollbackManager->rollback($rollbackData);

        // Reset step status back to pending via serialization round-trip
        $this->resetStepToPending($session, $stepId);
        $this->sessionManager->save($session);

        return $result;
    }

    /**
     * Rollback the last executed step.
     */
    public function rollbackLast(UpgradeSession $session): bool
    {
        $lastCompletedStepId = $this->findLastCompletedStepId($session);

        if ($lastCompletedStepId === null) {
            return false;
        }

        return $this->rollbackStep($session, $lastCompletedStepId);
    }

    private function executeTransformerStep(
        TransformerStep $step,
        UpgradeSession $session,
        RollbackManager $rollbackManager,
    ): StepResult {
        $snapshot = $rollbackManager->snapshot($step->id());

        try {
            $result = $step->execute($session->basePath);

            if (! $result->success) {
                $rollbackManager->rollback($snapshot);

                return new StepResult(
                    stepId: $step->id(),
                    category: $step->category(),
                    success: false,
                    description: $result->description,
                    rollbackData: $snapshot,
                    error: $result->error,
                );
            }

            $verification = $step->verify($session->basePath);

            if (! $verification->passed) {
                $rollbackManager->rollback($snapshot);

                return new StepResult(
                    stepId: $step->id(),
                    category: $step->category(),
                    success: false,
                    description: $result->description,
                    rollbackData: $snapshot,
                    error: 'Verification failed: ' . ($verification->error ?? 'unknown error'),
                );
            }

            return new StepResult(
                stepId: $step->id(),
                category: $step->category(),
                success: true,
                description: $result->description,
                rollbackData: $snapshot,
                filesModified: $result->filesModified,
                diff: $result->diff,
            );
        } catch (\Throwable $e) {
            $rollbackManager->rollback($snapshot);

            return new StepResult(
                stepId: $step->id(),
                category: $step->category(),
                success: false,
                description: 'Transformer execution failed',
                rollbackData: $snapshot,
                error: $e->getMessage(),
            );
        }
    }

    private function executeSimpleFixStep(
        SimpleFixStep $step,
        UpgradeSession $session,
        RollbackManager $rollbackManager,
    ): StepResult {
        $snapshot = $rollbackManager->snapshot($step->id());

        try {
            $result = $step->execute($session->basePath);

            if (! $result->success) {
                $rollbackManager->rollback($snapshot);

                return new StepResult(
                    stepId: $step->id(),
                    category: $step->category(),
                    success: false,
                    description: $result->description,
                    rollbackData: $snapshot,
                    error: $result->error,
                );
            }

            // Verify (syntax check)
            $verification = $step->verify($session->basePath);

            if (! $verification->passed) {
                $rollbackManager->rollback($snapshot);

                return new StepResult(
                    stepId: $step->id(),
                    category: $step->category(),
                    success: false,
                    description: $result->description,
                    rollbackData: $snapshot,
                    error: 'Verification failed: ' . ($verification->error ?? 'unknown error'),
                );
            }

            return new StepResult(
                stepId: $step->id(),
                category: $step->category(),
                success: true,
                description: $result->description,
                rollbackData: $snapshot,
                filesModified: $result->filesModified,
                diff: $result->diff,
            );
        } catch (\Throwable $e) {
            $rollbackManager->rollback($snapshot);

            return new StepResult(
                stepId: $step->id(),
                category: $step->category(),
                success: false,
                description: 'Simple fix execution failed',
                rollbackData: $snapshot,
                error: $e->getMessage(),
            );
        }
    }

    private function executeManualStep(ManualStep $step, UpgradeSession $session): StepResult
    {
        return $step->execute($session->basePath);
    }

    private function findNextPendingStep(UpgradeSession $session): ?UpgradeStepInterface
    {
        foreach ($session->plan->phases as $steps) {
            if (! is_array($steps)) {
                continue;
            }

            foreach ($steps as $step) {
                if ($step instanceof UpgradeStepInterface
                    && $session->getStepStatus($step->id()) === 'pending'
                ) {
                    return $step;
                }
            }
        }

        return null;
    }

    private function findStepById(UpgradeSession $session, string $stepId): ?UpgradeStepInterface
    {
        foreach ($session->plan->phases as $steps) {
            if (! is_array($steps)) {
                continue;
            }

            foreach ($steps as $step) {
                if ($step instanceof UpgradeStepInterface && $step->id() === $stepId) {
                    return $step;
                }
            }
        }

        return null;
    }

    private function findLastCompletedStepId(UpgradeSession $session): ?string
    {
        // Walk all phases in reverse to find last completed step
        $allSteps = [];

        foreach ($session->plan->phases as $steps) {
            if (! is_array($steps)) {
                continue;
            }

            foreach ($steps as $step) {
                if ($step instanceof UpgradeStepInterface) {
                    $allSteps[] = $step;
                }
            }
        }

        // Search from the end for the last completed
        for ($i = count($allSteps) - 1; $i >= 0; $i--) {
            if ($session->getStepStatus($allSteps[$i]->id()) === 'completed') {
                return $allSteps[$i]->id();
            }
        }

        return null;
    }

    private function markCompleteIfDone(UpgradeSession $session): void
    {
        if ($session->isComplete()) {
            $session->status = SessionStatus::Completed;
        }
    }

    /**
     * Reset a step back to pending status via serialization round-trip.
     *
     * UpgradeSession does not expose a markStepPending method, so we serialize
     * the session data, modify the step status, and write directly to disk.
     * The caller should reload the session if they need the updated in-memory state.
     */
    private function resetStepToPending(UpgradeSession $session, string $stepId): void
    {
        $data = $session->toArray();
        $data['steps'][$stepId] = [
            'status' => 'pending',
            'rollback_data' => null,
        ];

        $dir = $session->basePath . '/.upgrade-pilot';

        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        file_put_contents(
            $dir . '/session.json',
            json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
        );
    }
}
