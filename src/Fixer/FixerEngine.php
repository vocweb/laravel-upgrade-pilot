<?php

declare(strict_types=1);

namespace vocweb\UpgradePilot\Fixer;

use Illuminate\Support\Collection;

class FixerEngine
{
    /** @var FixerInterface[] */
    protected array $fixers;

    public function __construct()
    {
        $this->fixers = [
            new Fixers\CodeReplaceFixer(),
            new Fixers\ComposerUpdateFixer(),
            new Fixers\ComposerRemoveFixer(),
            new Fixers\AstReplaceFixer(),
        ];
    }

    /**
     * Preview all auto-fixable breaking changes without applying them.
     *
     * @param  Collection  $breakingChanges  Breaking changes from AnalysisResult
     * @param  string  $basePath  Project root directory
     * @return Collection<int, FixResult>
     */
    public function preview(Collection $breakingChanges, string $basePath): Collection
    {
        return $this->process($breakingChanges, $basePath, apply: false);
    }

    /**
     * Apply all auto-fixable breaking changes to the codebase.
     *
     * @param  Collection  $breakingChanges  Breaking changes from AnalysisResult
     * @param  string  $basePath  Project root directory
     * @return Collection<int, FixResult>
     */
    public function apply(Collection $breakingChanges, string $basePath): Collection
    {
        return $this->process($breakingChanges, $basePath, apply: true);
    }

    /**
     * Process breaking changes by previewing or applying fixes.
     *
     * @return Collection<int, FixResult>
     */
    protected function process(Collection $breakingChanges, string $basePath, bool $apply): Collection
    {
        return $breakingChanges
            ->filter(fn (array $change): bool => ! empty($change['auto_fix']) && ($change['auto_fix']['type'] ?? '') !== 'manual')
            ->map(function (array $change) use ($basePath, $apply): FixResult {
                $autoFix = $change['auto_fix'];
                $fixer = $this->resolveFixer($autoFix);

                if ($fixer === null) {
                    return new FixResult(
                        changeId: $change['id'] ?? 'unknown',
                        fixerType: $autoFix['type'] ?? 'unknown',
                        applied: false,
                        description: "No fixer available for type \"{$autoFix['type']}\".",
                        error: "Unsupported auto_fix type: {$autoFix['type']}",
                    );
                }

                try {
                    return $apply
                        ? $fixer->apply($change, $basePath)
                        : $fixer->preview($change, $basePath);
                } catch (\Throwable $e) {
                    return new FixResult(
                        changeId: $change['id'] ?? 'unknown',
                        fixerType: $autoFix['type'] ?? 'unknown',
                        applied: false,
                        description: 'Fixer encountered an error.',
                        error: $e->getMessage(),
                    );
                }
            })
            ->values();
    }

    /**
     * Resolve the first fixer that supports the given auto_fix configuration.
     */
    protected function resolveFixer(array $autoFix): ?FixerInterface
    {
        foreach ($this->fixers as $fixer) {
            if ($fixer->supports($autoFix)) {
                return $fixer;
            }
        }

        return null;
    }
}
