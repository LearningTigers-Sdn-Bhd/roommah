<?php

declare(strict_types=1);

namespace App\Enums\Commissions;

enum CommissionEntryType: string
{
    case Collected = 'collected';
    case Refunded = 'refunded';
    case RefundFee = 'refund_fee';
    case Commission = 'commission';
    case Adjustment = 'adjustment';
    case CarriedForward = 'carried_forward';
}
