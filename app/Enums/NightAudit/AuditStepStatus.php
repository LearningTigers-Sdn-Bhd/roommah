<?php

declare(strict_types=1);

namespace App\Enums\NightAudit;

enum AuditStepStatus: string
{
    case Running = 'running';
    case Completed = 'completed';
    case Failed = 'failed';

    public function canTransitionTo(self $target): bool
    {
        return match ($this) {
            self::Running => $target === self::Completed || $target === self::Failed,
            self::Failed => $target === self::Running,
            self::Completed => false,
        };
    }
}
