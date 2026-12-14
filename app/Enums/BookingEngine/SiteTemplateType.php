<?php

declare(strict_types=1);

namespace App\Enums\BookingEngine;

enum SiteTemplateType: string
{
    case Standard = 'standard';
    case Custom = 'custom';

    public function label(): string
    {
        return match ($this) {
            self::Standard => __('Standard'),
            self::Custom => __('Custom'),
        };
    }
}
