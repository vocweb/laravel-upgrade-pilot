<?php

declare(strict_types=1);

namespace vocweb\UpgradePilot\Commands;

use Illuminate\Console\Command;
use vocweb\UpgradePilot\Analysis\ProjectAnalyzer;
use vocweb\UpgradePilot\Commands\Concerns\OutputCompatibility;

class CiCommand extends Command
{
    use OutputCompatibility;
    protected $signature = 'upgrade:ci
        {--target= : Target Laravel major version (e.g., 13)}
        {--max-risk=6 : Maximum acceptable risk score (0-10)}
        {--format=text : Output format (text, json)}
        {--path= : Custom project path}';

    protected $description = 'CI/CD check — exits with code 1 if upgrade risk exceeds threshold';

    public function handle(ProjectAnalyzer $analyzer): int
    {
        $target = $this->option('target') ? (int) $this->option('target') : null;
        $maxRisk = (float) $this->option('max-risk');
        $format = $this->option('format');
        $basePath = $this->option('path') ?: null;

        try {
            $result = $analyzer->analyze($target, $basePath);
        } catch (\RuntimeException $e) {
            if ($format === 'json') {
                $this->line(json_encode([
                    'status' => 'error',
                    'message' => $e->getMessage(),
                ], JSON_PRETTY_PRINT));
            } else {
                $this->outputError($e->getMessage());
            }
            return self::FAILURE;
        }

        $passed = $result->riskScore <= $maxRisk;

        if ($format === 'json') {
            $this->line(json_encode([
                'status' => $passed ? 'pass' : 'fail',
                'risk_score' => $result->riskScore,
                'max_risk' => $maxRisk,
                'risk_level' => $result->riskLevel,
                'current_version' => $result->currentVersion,
                'target_version' => $result->targetMajor,
                'breaking_changes' => $result->breakingChanges->count(),
                'package_issues' => $result->packageIssues->count(),
                'auto_fixable_percent' => round($result->autoFixablePercent, 1),
            ], JSON_PRETTY_PRINT));
        } else {
            $statusIcon = $passed ? '✅' : '❌';
            $this->outputInfo("Laravel Upgrade Pilot — CI Check");
            $this->newLine();
            $this->outputTwoColumnDetail('Status', "{$statusIcon} " . ($passed ? 'PASS' : 'FAIL'));
            $this->outputTwoColumnDetail('Risk Score', "{$result->riskScore}/{$maxRisk} (max allowed)");
            $this->outputTwoColumnDetail('Risk Level', strtoupper($result->riskLevel));
            $this->outputTwoColumnDetail('Breaking Changes', (string) $result->breakingChanges->count());
            $this->outputTwoColumnDetail('Package Issues', (string) $result->packageIssues->count());
            $this->outputTwoColumnDetail('Auto-fixable', round($result->autoFixablePercent) . '%');

            if (!$passed) {
                $this->newLine();
                $this->outputError(
                    "Risk score {$result->riskScore} exceeds maximum {$maxRisk}. Run 'php artisan upgrade:analyze' for details."
                );
            }
        }

        return $passed ? self::SUCCESS : self::FAILURE;
    }
}
