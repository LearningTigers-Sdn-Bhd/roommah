<?php

declare(strict_types=1);

namespace App\Enums\Commissions;

enum CommissionService: string
{
    case BookingEngine = 'booking_engine';
    case ChannelManager = 'channel_manager';
}
