<?php

declare(strict_types=1);

namespace vocweb\UpgradePilot\Commands\Concerns;

trait OutputCompatibility
{
    protected function outputInfo(string $message): void
    {
        if (isset($this->components)) {
            $this->components->info($message);
        } else {
            $this->info($message);
        }
    }

    protected function outputError(string $message): void
    {
        if (isset($this->components)) {
            $this->components->error($message);
        } else {
            $this->error($message);
        }
    }

    protected function outputWarn(string $message): void
    {
        if (isset($this->components)) {
            $this->components->warn($message);
        } else {
            $this->warn($message);
        }
    }

    protected function outputTwoColumnDetail(string $left, string $right): void
    {
        if (isset($this->components) && method_exists($this->components, 'twoColumnDetail')) {
            $this->components->twoColumnDetail($left, $right);
        } else {
            // Strip style tags for plain output
            $plainLeft = preg_replace('/<[^>]+>/', '', $left);
            $plainRight = preg_replace('/<[^>]+>/', '', $right);
            $this->line(sprintf('  %-40s %s', $plainLeft, $plainRight));
        }
    }
}
