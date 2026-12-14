<?php

declare(strict_types=1);

namespace App\Enums\Commissions;

enum PayoutVoucherStatus: string
{
    case Draft = 'draft';
    case Approved = 'approved';
    case Paid = 'paid';
    case CarriedForward = 'carried_forward';

    public function canTransitionTo(self $status): bool
    {
        return match ($this) {
            self::Draft => $status === self::Approved || $status === self::CarriedForward,
            self::Approved => $status === self::Paid,
            self::Paid, self::CarriedForward => false,
        };
    }

    public function isVisibleToProperty(): bool
    {
        return $this !== self::Draft;
    }
}
