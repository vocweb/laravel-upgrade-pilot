<?php

declare(strict_types=1);

namespace vocweb\UpgradePilot\ConfigDiff;

class DiffFormatter
{
    /**
     * Format a list of config differences as a human-readable string.
     *
     * @param array<int, array{key: string, type: string, old: mixed, new: mixed}> $diffs
     * @param string $filename
     * @return string
     */
    public function format(array $diffs, string $filename): string
    {
        if (empty($diffs)) {
            return "No differences found in {$filename}";
        }

        $output = "--- {$filename} (current)\n+++ {$filename} (target)\n\n";

        foreach ($diffs as $diff) {
            $output .= match ($diff['type']) {
                'added' => "+ {$diff['key']}: " . $this->formatValue($diff['new']) . "\n",
                'removed' => "- {$diff['key']}: " . $this->formatValue($diff['old']) . "\n",
                'changed' => "~ {$diff['key']}: " . $this->formatValue($diff['old']) . " → " . $this->formatValue($diff['new']) . "\n",
                default => "  {$diff['key']}\n",
            };
        }

        return $output;
    }

    /**
     * Format a value for display.
     */
    protected function formatValue(mixed $value): string
    {
        if (is_null($value)) {
            return 'null';
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        if (is_array($value)) {
            return json_encode($value, JSON_UNESCAPED_UNICODE);
        }

        return (string) $value;
    }
}
