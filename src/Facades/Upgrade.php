<?php

namespace vocweb\UpgradePilot\Facades;

use Illuminate\Support\Facades\Facade;
use vocweb\UpgradePilot\Analysis\AnalysisResult;
use vocweb\UpgradePilot\Analysis\ProjectAnalyzer;

/**
 * @method static AnalysisResult analyze(?int $targetMajor = null, ?string $basePath = null)
 *
 * @see \vocweb\UpgradePilot\Analysis\ProjectAnalyzer
 */
class Upgrade extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return ProjectAnalyzer::class;
    }
}
