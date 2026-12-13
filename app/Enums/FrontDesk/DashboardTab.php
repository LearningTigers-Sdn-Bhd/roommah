<?php

declare(strict_types=1);

namespace App\Enums\FrontDesk;

/**
 * Tabs on the Front Desk Dashboard.
 */
enum DashboardTab: string
{
    case Performance = 'performance';
    case Today = 'today';
}
