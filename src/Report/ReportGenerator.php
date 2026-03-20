<?php

namespace vocweb\UpgradePilot\Report;

use vocweb\UpgradePilot\Analysis\AnalysisResult;

class ReportGenerator
{
    public function toJson(AnalysisResult $result): string
    {
        return json_encode($result->toArray(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    }

    public function toMarkdown(AnalysisResult $result): string
    {
        $md = "# Laravel Upgrade Pilot — Analysis Report\n\n";
        $md .= "**Generated:** " . now()->format('Y-m-d H:i:s') . "\n\n";
        $md .= "## Overview\n\n";
        $md .= "| Metric | Value |\n|--------|-------|\n";
        $md .= "| Current Version | Laravel {$result->currentVersion} |\n";
        $md .= "| Target Version | Laravel {$result->targetMajor}.x |\n";
        $md .= "| PHP Version | {$result->phpVersion} (requires {$result->requiredPhpVersion}+) |\n";
        $md .= "| Risk Score | {$result->riskScore}/10 (" . strtoupper($result->riskLevel) . ") |\n";
        $md .= "| Estimated Effort | {$result->estimatedEffort} |\n";
        $md .= "| Auto-fixable | " . round($result->autoFixablePercent) . "% |\n\n";

        if ($result->packageIssues->isNotEmpty()) {
            $md .= "## Package Issues\n\n";
            $md .= "| Package | Current | Status | Note |\n|---------|---------|--------|------|\n";
            foreach ($result->packageIssues as $pkg) {
                $md .= "| {$pkg['name']} | {$pkg['current_version']} | {$pkg['status']} | {$pkg['message']} |\n";
            }
            $md .= "\n";
        }

        if ($result->breakingChanges->isNotEmpty()) {
            $md .= "## Breaking Changes\n\n";
            foreach (['high', 'medium', 'low'] as $severity) {
                $changes = $result->breakingChanges->where('severity', $severity);
                if ($changes->isEmpty()) {
                    continue;
                }
                $md .= "### " . strtoupper($severity) . " ({$changes->count()})\n\n";
                foreach ($changes as $change) {
                    $md .= "- **{$change['title']}**";
                    if (! empty($change['description'])) {
                        $md .= " — {$change['description']}";
                    }
                    $md .= " ({$change['match_count']} occurrences)";
                    if (! empty($change['auto_fix'])) {
                        $md .= " `[auto-fixable]`";
                    }
                    $md .= "\n";
                    foreach (array_slice($change['matched_files'] ?? [], 0, 5) as $file) {
                        $md .= "  - `{$file['file']}`\n";
                    }
                }
                $md .= "\n";
            }
        }

        return $md;
    }

    public function toHtml(AnalysisResult $result): string
    {
        $riskColor = match ($result->riskLevel) {
            'low' => '#22c55e',
            'medium' => '#eab308',
            'high' => '#ef4444',
            'critical' => '#dc2626',
            default => '#6b7280',
        };

        $date = now()->format('Y-m-d H:i:s');
        $phpColor = $result->phpCompatible ? '#16a34a' : '#dc2626';

        $packageRows = '';
        foreach ($result->packageIssues as $pkg) {
            $statusClass = match ($pkg['status']) {
                'incompatible' => 'badge-red',
                'abandoned' => 'badge-red',
                'needs_upgrade' => 'badge-yellow',
                default => 'badge-gray',
            };
            $packageRows .= "<tr>
                <td><code>{$pkg['name']}</code></td>
                <td>{$pkg['current_version']}</td>
                <td>" . ($pkg['latest_version'] ?? '-') . "</td>
                <td><span class='{$statusClass}'>{$pkg['status']}</span></td>
                <td>{$pkg['message']}</td>
            </tr>";
        }

        $breakingRows = '';
        foreach ($result->breakingChanges as $change) {
            $sevClass = match ($change['severity']) {
                'high' => 'badge-red',
                'medium' => 'badge-yellow',
                default => 'badge-green',
            };
            $autoFix = ! empty($change['auto_fix']) ? '<span class="badge-blue">auto-fixable</span>' : '';
            $files = implode('<br>', array_map(
                fn ($f) => "<code>{$f['file']}</code>",
                array_slice($change['matched_files'] ?? [], 0, 5)
            ));
            $breakingRows .= "<tr>
                <td><span class='{$sevClass}'>{$change['severity']}</span></td>
                <td><strong>{$change['title']}</strong><br><small>{$change['description']}</small></td>
                <td>{$change['match_count']}</td>
                <td>{$autoFix}</td>
                <td>{$files}</td>
            </tr>";
        }

        return <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Laravel Upgrade Pilot — Report</title>
<style>
  * { margin: 0; padding: 0; box-sizing: border-box; }
  body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif; background: #f8fafc; color: #1e293b; padding: 2rem; line-height: 1.6; }
  .container { max-width: 1100px; margin: 0 auto; }
  h1 { font-size: 1.5rem; font-weight: 600; margin-bottom: 0.5rem; }
  h2 { font-size: 1.15rem; font-weight: 600; margin: 2rem 0 0.75rem; padding-bottom: 0.5rem; border-bottom: 1px solid #e2e8f0; }
  .meta { color: #64748b; font-size: 0.85rem; margin-bottom: 1.5rem; }
  .grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 1rem; margin-bottom: 1.5rem; }
  .card { background: #fff; border-radius: 8px; padding: 1rem 1.25rem; border: 1px solid #e2e8f0; }
  .card-label { font-size: 0.75rem; color: #64748b; text-transform: uppercase; letter-spacing: 0.05em; }
  .card-value { font-size: 1.5rem; font-weight: 600; margin-top: 4px; }
  table { width: 100%; border-collapse: collapse; background: #fff; border-radius: 8px; overflow: hidden; border: 1px solid #e2e8f0; margin-bottom: 1rem; }
  th { background: #f1f5f9; text-align: left; padding: 0.6rem 0.75rem; font-size: 0.8rem; font-weight: 600; color: #475569; text-transform: uppercase; letter-spacing: 0.05em; }
  td { padding: 0.6rem 0.75rem; border-top: 1px solid #e2e8f0; font-size: 0.875rem; vertical-align: top; }
  code { background: #f1f5f9; padding: 2px 6px; border-radius: 4px; font-size: 0.8rem; }
  .badge-red { background: #fef2f2; color: #dc2626; padding: 2px 8px; border-radius: 4px; font-size: 0.75rem; font-weight: 500; }
  .badge-yellow { background: #fefce8; color: #ca8a04; padding: 2px 8px; border-radius: 4px; font-size: 0.75rem; font-weight: 500; }
  .badge-green { background: #f0fdf4; color: #16a34a; padding: 2px 8px; border-radius: 4px; font-size: 0.75rem; font-weight: 500; }
  .badge-blue { background: #eff6ff; color: #2563eb; padding: 2px 8px; border-radius: 4px; font-size: 0.75rem; font-weight: 500; }
  .badge-gray { background: #f8fafc; color: #64748b; padding: 2px 8px; border-radius: 4px; font-size: 0.75rem; font-weight: 500; }
  .risk-indicator { display: inline-block; width: 12px; height: 12px; border-radius: 50%; }
  small { color: #64748b; }
</style>
</head>
<body>
<div class="container">
  <h1>Laravel Upgrade Pilot — Analysis Report</h1>
  <p class="meta">Generated: {$date}</p>

  <div class="grid">
    <div class="card">
      <div class="card-label">Current → Target</div>
      <div class="card-value">L{$result->currentMajor} → L{$result->targetMajor}</div>
    </div>
    <div class="card">
      <div class="card-label">Risk Score</div>
      <div class="card-value" style="color:{$riskColor}">{$result->riskScore}/10</div>
    </div>
    <div class="card">
      <div class="card-label">Estimated Effort</div>
      <div class="card-value" style="font-size:1.1rem">{$result->estimatedEffort}</div>
    </div>
    <div class="card">
      <div class="card-label">Auto-fixable</div>
      <div class="card-value" style="color:#2563eb">{$result->autoFixablePercent}%</div>
    </div>
    <div class="card">
      <div class="card-label">PHP</div>
      <div class="card-value" style="font-size:1rem;color:{$phpColor}">{$result->phpVersion}</div>
    </div>
    <div class="card">
      <div class="card-label">Total Issues</div>
      <div class="card-value">{$result->totalIssues()}</div>
    </div>
  </div>

  <h2>Package Compatibility ({$result->packageIssues->count()} issues)</h2>
  <table>
    <tr><th>Package</th><th>Current</th><th>Latest</th><th>Status</th><th>Note</th></tr>
    {$packageRows}
  </table>

  <h2>Breaking Changes ({$result->breakingChanges->count()} found)</h2>
  <table>
    <tr><th>Severity</th><th>Issue</th><th>Occurrences</th><th>Fix</th><th>Files</th></tr>
    {$breakingRows}
  </table>

  <h2>Next Steps</h2>
  <ol style="padding-left:1.5rem;margin-top:0.75rem">
    <li style="margin-bottom:0.5rem">Fix all <span class="badge-red">HIGH</span> severity breaking changes</li>
    <li style="margin-bottom:0.5rem">Update incompatible packages or find alternatives</li>
    <li style="margin-bottom:0.5rem">Review config file differences</li>
    <li style="margin-bottom:0.5rem">Run test suite after upgrade: <code>php artisan test</code></li>
    <li style="margin-bottom:0.5rem">Re-run analysis to verify: <code>php artisan upgrade:analyze</code></li>
  </ol>
</div>
</body>
</html>
HTML;
    }
}
