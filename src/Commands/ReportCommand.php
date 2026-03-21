<?php

namespace vocweb\UpgradePilot\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use vocweb\UpgradePilot\Analysis\ProjectAnalyzer;
use vocweb\UpgradePilot\Commands\Concerns\OutputCompatibility;
use vocweb\UpgradePilot\Report\ReportGenerator;

class ReportCommand extends Command
{
    use OutputCompatibility;
    protected $signature = 'upgrade:report
        {--target= : Target Laravel major version}
        {--format=html : Report format (html, json, markdown)}
        {--output= : Custom output path}';

    protected $description = 'Generate a detailed upgrade analysis report';

    public function handle(ProjectAnalyzer $analyzer): int
    {
        $target = $this->option('target') ? (int) $this->option('target') : null;
        $format = $this->option('format');

        $this->outputInfo('Generating upgrade report...');

        try {
            $result = $analyzer->analyze($target);
        } catch (\RuntimeException $e) {
            $this->outputError($e->getMessage());

            return self::FAILURE;
        }

        $outputDir = $this->option('output')
            ?: config('upgrade-pilot.report.output_path') ?? storage_path('upgrade-pilot');

        File::ensureDirectoryExists($outputDir);

        $generator = new ReportGenerator();
        $filename = match ($format) {
            'json' => 'upgrade-report.json',
            'markdown', 'md' => 'upgrade-report.md',
            default => 'upgrade-report.html',
        };

        $outputPath = $outputDir . '/' . $filename;

        $content = match ($format) {
            'json' => $generator->toJson($result),
            'markdown', 'md' => $generator->toMarkdown($result),
            default => $generator->toHtml($result),
        };

        File::put($outputPath, $content);

        $this->outputInfo("Report saved to: {$outputPath}");

        if ($format === 'html') {
            $this->line("  Open in browser: <fg=cyan>file://{$outputPath}</>");
        }

        return self::SUCCESS;
    }
}
