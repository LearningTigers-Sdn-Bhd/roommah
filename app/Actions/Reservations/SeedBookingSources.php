<?php

declare(strict_types=1);

namespace App\Actions\Reservations;

use App\Enums\Reservations\BookingSourceIcon;
use App\Enums\Reservations\BookingSourceType;
use App\Enums\Reservations\SwatchColor;
use App\Models\Property\Property;
use App\Models\Reservations\BookingSource;
use Illuminate\Support\Facades\DB;

final class SeedBookingSources
{
    /**
     * Phone, WhatsApp and Email are added only while the property has no source of its own. The system sources are
     * restored by type every time. The Booking Engine source is created when the booking site is published.
     */
    public function __invoke(Property $property): void
    {
        DB::transaction(function () use ($property): void {
            $locked = Property::query()->lockForUpdate()->findOrFail($property->id);

            if (! BookingSource::query()->withTrashed()->where('property_id', $locked->id)->where('is_system', false)->exists()) {
                $this->create($locked, 'Phone', BookingSourceType::Direct, 1, BookingSourceIcon::Phone, SwatchColor::Gray);
                $this->create($locked, 'WhatsApp', BookingSourceType::Direct, 2, BookingSourceIcon::MessageCircle, SwatchColor::Green);
                $this->create($locked, 'Email', BookingSourceType::Direct, 3, BookingSourceIcon::Mail, SwatchColor::Blue);
            }

            $this->restoreSystem($locked, 'Company / Travel agent', BookingSourceType::Company, 1000, BookingSourceIcon::BriefcaseBusiness, SwatchColor::Amber);
            $this->restoreSystem($locked, 'Walk-in', BookingSourceType::WalkIn, 1001, BookingSourceIcon::Footprints, SwatchColor::Teal);
        });
    }

    private function restoreSystem(Property $property, string $name, BookingSourceType $type, int $sortOrder, BookingSourceIcon $icon, SwatchColor $color): void
    {
        if (BookingSource::query()->withTrashed()->where('property_id', $property->id)->where('type', $type)->where('is_system', true)->exists()) {
            return;
        }

        $this->create($property, $name, $type, $sortOrder, $icon, $color, isSystem: true);
    }

    private function create(Property $property, string $name, BookingSourceType $type, int $sortOrder, BookingSourceIcon $icon, SwatchColor $color, bool $isSystem = false): void
    {
        $source = new BookingSource([
            'name' => $name,
            'type' => $type,
            'is_active' => true,
            'sort_order' => $sortOrder,
            'badge_icon' => $icon,
            'badge_color' => $color,
        ]);
        $source->forceFill(['property_id' => $property->id, 'is_system' => $isSystem])->save();
    }
}
