<?php

declare(strict_types=1);

namespace vocweb\UpgradePilot\Assistant\DTOs;

class UpgradeSession
{
    public SessionStatus $status;

    /** @var array<string, array{status: string, rollback_data: ?array}> */
    private array $steps = [];

    /** @var array<int, array{action: string, step_id: string, timestamp: string, detail: ?string}> */
    private array $history = [];

    public function __construct(
        public readonly string $id,
        public readonly string $basePath,
        public UpgradePlan $plan,
        SessionStatus $status = SessionStatus::Pending,
    ) {
        $this->status = $status;
        $this->initializeSteps();
    }

    public function markStepCompleted(string $stepId, ?array $rollbackData = null): void
    {
        $this->steps[$stepId] = [
            'status' => 'completed',
            'rollback_data' => $rollbackData,
        ];

        $this->addHistory('completed', $stepId);
    }

    public function markStepSkipped(string $stepId): void
    {
        $this->steps[$stepId] = [
            'status' => 'skipped',
            'rollback_data' => null,
        ];

        $this->addHistory('skipped', $stepId);
    }

    public function markStepFailed(string $stepId, string $error): void
    {
        $this->steps[$stepId] = [
            'status' => 'failed',
            'rollback_data' => null,
        ];

        $this->addHistory('failed', $stepId, $error);
    }

    public function getStepStatus(string $stepId): string
    {
        return $this->steps[$stepId]['status'] ?? 'pending';
    }

    public function getStepRollbackData(string $stepId): ?array
    {
        return $this->steps[$stepId]['rollback_data'] ?? null;
    }

    public function progress(): SessionProgress
    {
        $completed = 0;
        $skipped = 0;
        $failed = 0;
        $pending = 0;

        foreach ($this->steps as $step) {
            match ($step['status']) {
                'completed' => $completed++,
                'skipped' => $skipped++,
                'failed' => $failed++,
                default => $pending++,
            };
        }

        return new SessionProgress(
            completed: $completed,
            skipped: $skipped,
            failed: $failed,
            pending: $pending,
            total: count($this->steps),
        );
    }

    public function isComplete(): bool
    {
        return $this->progress()->isComplete();
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'base_path' => $this->basePath,
            'status' => $this->status->value,
            'plan' => $this->plan->toArray(),
            'steps' => $this->steps,
            'history' => $this->history,
        ];
    }

    public static function fromArray(array $data): self
    {
        $planData = $data['plan'];

        // Reconstruct the plan without live step objects (phases stored as serialized arrays)
        $plan = new UpgradePlan(
            fromVersion: $planData['from_version'],
            toVersion: $planData['to_version'],
            phases: $planData['phases'],
            totalSteps: $planData['total_steps'],
            autoFixableSteps: $planData['auto_fixable_steps'],
            estimatedTotalEffort: $planData['estimated_total_effort'],
        );

        $session = new self(
            id: $data['id'],
            basePath: $data['base_path'],
            plan: $plan,
            status: SessionStatus::from($data['status']),
        );

        // Restore step states (overwrite initialized defaults)
        $session->steps = $data['steps'] ?? [];
        $session->history = $data['history'] ?? [];

        return $session;
    }

    private function initializeSteps(): void
    {
        foreach ($this->plan->phases as $steps) {
            if (is_array($steps)) {
                foreach ($steps as $step) {
                    $stepId = is_object($step) && method_exists($step, 'id')
                        ? $step->id()
                        : ($step['id'] ?? null);

                    if ($stepId !== null) {
                        $this->steps[$stepId] = [
                            'status' => 'pending',
                            'rollback_data' => null,
                        ];
                    }
                }
            }
        }
    }

    private function addHistory(string $action, string $stepId, ?string $detail = null): void
    {
        $this->history[] = [
            'action' => $action,
            'step_id' => $stepId,
            'timestamp' => date('c'),
            'detail' => $detail,
        ];
    }
}
