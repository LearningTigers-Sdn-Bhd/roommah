<?php

declare(strict_types=1);

namespace App\Enums\Property;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum PropertyType: string
{
    case Hotel = 'hotel';
    case Hostel = 'hostel';
    case Resort = 'resort';
    case ServicedApartment = 'serviced_apartment';
    case Homestay = 'homestay';

    public function label(): string
    {
        return match ($this) {
            self::Hotel => __('Hotel'),
            self::Hostel => __('Hostel'),
            self::Resort => __('Resort'),
            self::ServicedApartment => __('Serviced apartment'),
            self::Homestay => __('Homestay'),
        };
    }
}
