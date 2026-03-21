<?php

namespace vocweb\UpgradePilot\Commands;

use Illuminate\Console\Command;
use vocweb\UpgradePilot\Analysis\VersionDetector;
use vocweb\UpgradePilot\Commands\Concerns\OutputCompatibility;
use vocweb\UpgradePilot\PackageScanner\PackagistClient;

class CheckPackagesCommand extends Command
{
    use OutputCompatibility;
    protected $signature = 'upgrade:packages
        {--target= : Target Laravel major version}
        {--json : Output as JSON}';

    protected $description = 'Check all Composer packages for compatibility with target Laravel version';

    public function handle(VersionDetector $detector, PackagistClient $client): int
    {
        $currentVersion = $detector->detectLaravelVersion();
        $currentMajor = $detector->getMajorVersion($currentVersion ?? '0');
        $targetMajor = $this->option('target') ? (int) $this->option('target') : $currentMajor + 1;

        $this->outputInfo("Checking package compatibility: Laravel {$currentMajor} → {$targetMajor}");
        $this->newLine();

        $packages = $detector->getInstalledPackages();
        $this->outputInfo('Scanning ' . count($packages) . ' packages...');

        $results = $client->checkCompatibility($packages, $targetMajor);

        if ($this->option('json')) {
            $this->line(json_encode($results->toArray(), JSON_PRETTY_PRINT));

            return self::SUCCESS;
        }

        $compatible = $results->where('status', 'compatible')->count();
        $issues = $results->whereNotIn('status', ['compatible'])->count();

        // Show issues first
        $rows = [];
        foreach ($results as $pkg) {
            $statusIcon = match ($pkg['status']) {
                'compatible' => '✅',
                'needs_upgrade' => '⬆️',
                'incompatible' => '❌',
                'abandoned' => '💀',
                'unknown' => '❓',
                default => '·',
            };

            $rows[] = [
                $statusIcon . ' ' . $pkg['name'],
                $pkg['current_version'],
                $pkg['latest_version'] ?? '-',
                $pkg['status'],
                mb_substr($pkg['message'], 0, 60),
            ];
        }

        $this->table(
            ['Package', 'Current', 'Latest', 'Status', 'Note'],
            $rows
        );

        $this->newLine();
        $this->outputTwoColumnDetail('Compatible', "<fg=green>{$compatible}</>");
        $this->outputTwoColumnDetail('Issues', $issues > 0 ? "<fg=red>{$issues}</>" : '0');

        return $issues > 0 ? self::FAILURE : self::SUCCESS;
    }
}
