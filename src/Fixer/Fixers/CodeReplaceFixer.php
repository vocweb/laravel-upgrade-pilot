<?php

declare(strict_types=1);

namespace vocweb\UpgradePilot\Fixer\Fixers;

use vocweb\UpgradePilot\Fixer\FixerInterface;
use vocweb\UpgradePilot\Fixer\FixResult;

class CodeReplaceFixer implements FixerInterface
{
    public function supports(array $autoFix): bool
    {
        return ($autoFix['type'] ?? '') === 'code_replace';
    }

    public function preview(array $change, string $basePath): FixResult
    {
        $autoFix = $change['auto_fix'];
        $search = $autoFix['search'] ?? '';
        $replace = $autoFix['replace'] ?? '';
        $changeId = $change['id'] ?? 'unknown';

        if ($search === '' || $search === $replace) {
            return new FixResult(
                changeId: $changeId,
                fixerType: 'code_replace',
                applied: false,
                description: 'Nothing to replace.',
            );
        }

        $matchedFiles = $change['matched_files'] ?? [];
        $diffParts = [];
        $affectedFiles = [];

        foreach ($matchedFiles as $fileEntry) {
            $relativePath = $fileEntry['file'];
            $absolutePath = $basePath . '/' . $relativePath;

            if (! file_exists($absolutePath)) {
                continue;
            }

            $content = file_get_contents($absolutePath);

            if (! str_contains($content, $search)) {
                continue;
            }

            $diff = $this->generateUnifiedDiff($relativePath, $content, $search, $replace);

            if ($diff !== '') {
                $diffParts[] = $diff;
                $affectedFiles[] = $relativePath;
            }
        }

        if (empty($diffParts)) {
            return new FixResult(
                changeId: $changeId,
                fixerType: 'code_replace',
                applied: false,
                description: "No occurrences of search string found in matched files.",
            );
        }

        return new FixResult(
            changeId: $changeId,
            fixerType: 'code_replace',
            applied: false,
            description: sprintf(
                'Would replace "%s" with "%s" in %d file(s).',
                mb_substr($search, 0, 60),
                mb_substr($replace, 0, 60),
                count($affectedFiles),
            ),
            filesModified: $affectedFiles,
            diff: implode("\n", $diffParts),
        );
    }

    public function apply(array $change, string $basePath): FixResult
    {
        $autoFix = $change['auto_fix'];
        $search = $autoFix['search'] ?? '';
        $replace = $autoFix['replace'] ?? '';
        $changeId = $change['id'] ?? 'unknown';

        if ($search === '' || $search === $replace) {
            return new FixResult(
                changeId: $changeId,
                fixerType: 'code_replace',
                applied: false,
                description: 'Nothing to replace.',
            );
        }

        $matchedFiles = $change['matched_files'] ?? [];
        $modifiedFiles = [];
        $diffParts = [];

        foreach ($matchedFiles as $fileEntry) {
            $relativePath = $fileEntry['file'];
            $absolutePath = $basePath . '/' . $relativePath;

            if (! file_exists($absolutePath)) {
                continue;
            }

            $content = file_get_contents($absolutePath);

            if (! str_contains($content, $search)) {
                continue;
            }

            $diff = $this->generateUnifiedDiff($relativePath, $content, $search, $replace);
            $newContent = str_replace($search, $replace, $content);

            file_put_contents($absolutePath, $newContent);

            $modifiedFiles[] = $relativePath;

            if ($diff !== '') {
                $diffParts[] = $diff;
            }
        }

        if (empty($modifiedFiles)) {
            return new FixResult(
                changeId: $changeId,
                fixerType: 'code_replace',
                applied: false,
                description: "No occurrences of search string found in matched files.",
            );
        }

        return new FixResult(
            changeId: $changeId,
            fixerType: 'code_replace',
            applied: true,
            description: sprintf(
                'Replaced "%s" with "%s" in %d file(s).',
                mb_substr($search, 0, 60),
                mb_substr($replace, 0, 60),
                count($modifiedFiles),
            ),
            filesModified: $modifiedFiles,
            diff: implode("\n", $diffParts),
        );
    }

    /**
     * Generate a unified diff showing the search-to-replace transformation for a single file.
     */
    protected function generateUnifiedDiff(string $relativePath, string $content, string $search, string $replace): string
    {
        $lines = explode("\n", $content);
        $newContent = str_replace($search, $replace, $content);
        $newLines = explode("\n", $newContent);

        $hunks = $this->computeHunks($lines, $newLines);

        if (empty($hunks)) {
            return '';
        }

        $output = [];
        $output[] = "--- a/{$relativePath}";
        $output[] = "+++ b/{$relativePath}";

        foreach ($hunks as $hunk) {
            $output[] = $hunk;
        }

        return implode("\n", $output);
    }

    /**
     * Compute unified diff hunks between old and new line arrays.
     *
     * @param  array<int, string>  $oldLines
     * @param  array<int, string>  $newLines
     * @return array<int, string>
     */
    protected function computeHunks(array $oldLines, array $newLines): array
    {
        $contextLines = 3;
        $oldCount = count($oldLines);
        $newCount = count($newLines);
        $hunks = [];

        // Find changed regions by comparing lines
        $changes = [];
        $maxLen = max($oldCount, $newCount);

        $oldIdx = 0;
        $newIdx = 0;

        while ($oldIdx < $oldCount || $newIdx < $newCount) {
            if ($oldIdx < $oldCount && $newIdx < $newCount && $oldLines[$oldIdx] === $newLines[$newIdx]) {
                $oldIdx++;
                $newIdx++;

                continue;
            }

            // Found a difference — determine the extent
            $changeStartOld = $oldIdx;
            $changeStartNew = $newIdx;

            // Advance through differing lines to find where they re-sync
            $synced = false;

            for ($look = 1; $look <= max($oldCount - $oldIdx, $newCount - $newIdx); $look++) {
                // Try to find a sync point where lines match again
                for ($o = 0; $o <= min($look, $oldCount - $changeStartOld); $o++) {
                    $n = $look - $o;

                    if ($n < 0 || ($changeStartNew + $n) >= $newCount || ($changeStartOld + $o) >= $oldCount) {
                        continue;
                    }

                    if ($oldLines[$changeStartOld + $o] === $newLines[$changeStartNew + $n]) {
                        // Found sync point
                        $changes[] = [
                            'old_start' => $changeStartOld,
                            'old_count' => $o,
                            'new_start' => $changeStartNew,
                            'new_count' => $n,
                        ];
                        $oldIdx = $changeStartOld + $o;
                        $newIdx = $changeStartNew + $n;
                        $synced = true;

                        break;
                    }
                }

                if ($synced) {
                    break;
                }
            }

            if (! $synced) {
                // Remaining lines are all different
                $changes[] = [
                    'old_start' => $changeStartOld,
                    'old_count' => $oldCount - $changeStartOld,
                    'new_start' => $changeStartNew,
                    'new_count' => $newCount - $changeStartNew,
                ];

                break;
            }
        }

        if (empty($changes)) {
            return [];
        }

        // Merge nearby changes and generate hunks with context
        foreach ($changes as $change) {
            $hunkStartOld = max(0, $change['old_start'] - $contextLines);
            $hunkStartNew = max(0, $change['new_start'] - $contextLines);
            $hunkEndOld = min($oldCount, $change['old_start'] + $change['old_count'] + $contextLines);
            $hunkEndNew = min($newCount, $change['new_start'] + $change['new_count'] + $contextLines);

            $hunkOldSize = $hunkEndOld - $hunkStartOld;
            $hunkNewSize = $hunkEndNew - $hunkStartNew;

            $header = sprintf(
                '@@ -%d,%d +%d,%d @@',
                $hunkStartOld + 1,
                $hunkOldSize,
                $hunkStartNew + 1,
                $hunkNewSize,
            );

            $hunkLines = [$header];

            // Context before
            for ($i = $hunkStartOld; $i < $change['old_start']; $i++) {
                $hunkLines[] = ' ' . $oldLines[$i];
            }

            // Removed lines
            for ($i = $change['old_start']; $i < $change['old_start'] + $change['old_count']; $i++) {
                if ($i < $oldCount) {
                    $hunkLines[] = '-' . $oldLines[$i];
                }
            }

            // Added lines
            for ($i = $change['new_start']; $i < $change['new_start'] + $change['new_count']; $i++) {
                if ($i < $newCount) {
                    $hunkLines[] = '+' . $newLines[$i];
                }
            }

            // Context after
            $afterStart = $change['old_start'] + $change['old_count'];

            for ($i = $afterStart; $i < $hunkEndOld; $i++) {
                if ($i < $oldCount) {
                    $hunkLines[] = ' ' . $oldLines[$i];
                }
            }

            $hunks[] = implode("\n", $hunkLines);
        }

        return $hunks;
    }
}
