<?php

declare(strict_types=1);

namespace App\Enums\BookingEngine;

enum NearbyPlaceStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Pending => __('Pending'),
            self::Approved => __('Approved'),
            self::Rejected => __('Rejected'),
        };
    }

    public function canTransitionTo(self $status): bool
    {
        return in_array($status, match ($this) {
            self::Pending => [self::Approved, self::Rejected],
            self::Approved => [self::Rejected],
            self::Rejected => [self::Approved],
        }, true);
    }
}
