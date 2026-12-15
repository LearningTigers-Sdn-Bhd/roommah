<?php

declare(strict_types=1);

namespace App\Listeners\Platform;

use App\Actions\Platform\ReportIncident;
use Illuminate\Queue\Events\JobFailed;

final class ReportFailedJob
{
    public function __construct(private ReportIncident $report) {}

    public function handle(JobFailed $event): void
    {
        if (app()->environment(['production', 'staging'])) {
            ($this->report)($event->exception, true);
        }
    }
}
