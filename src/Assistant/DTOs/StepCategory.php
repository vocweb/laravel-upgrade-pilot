<?php

declare(strict_types=1);

namespace vocweb\UpgradePilot\Assistant\DTOs;

enum StepCategory: string
{
    case SimpleFix = 'simple_fix';
    case Transformation = 'transformation';
    case Manual = 'manual';
}
