<?php

declare(strict_types=1);

namespace vocweb\UpgradePilot\Assistant\DTOs;

enum SessionStatus: string
{
    case Pending = 'pending';
    case InProgress = 'in_progress';
    case Paused = 'paused';
    case Completed = 'completed';
    case Failed = 'failed';
}
