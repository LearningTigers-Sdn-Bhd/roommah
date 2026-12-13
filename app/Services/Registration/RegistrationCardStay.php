<?php

declare(strict_types=1);

namespace App\Services\Registration;

use App\Enums\Registration\FieldVisibility;
use App\Models\Property\Property;
use App\Models\Registration\RegistrationCardFieldSetting;
use App\Models\Reservations\UnitGuest;
use App\Models\Reservations\UnitNight;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Computes server-authoritative display-only stay and price values for a registration card.
 */
final class RegistrationCardStay
{
    /**
     * @return array<string, string>
     */
    public function valuesFor(UnitGuest $unitGuest, Property $property): array
    {
        $property->loadMissing('settings');
        $unitGuest->loadMissing([
            'reservationUnit.reservation',
            'reservationUnit.roomType',
            'reservationUnit.nights.room',
            'reservationUnit.nights.bed',
        ]);

        $unit = $unitGuest->reservationUnit;
        $reservation = $unit->reservation;
        $settings = $property->settings;
        $currency = $settings !== null ? $settings->currency : 'MYR';
        $checkInTime = $settings !== null ? substr($settings->check_in_time, 0, 5) : '15:00';
        $checkOutTime = $settings !== null ? substr($settings->check_out_time, 0, 5) : '12:00';

        $nightsCount = max(1, (int) $unit->arrival_date->diffInDays($unit->departure_date));
        $firstNight = $unit->nights->sortBy('date')->first();

        $roomLabel = $unit->roomType->name;

        if ($firstNight instanceof UnitNight && $firstNight->room !== null) {
            $roomLabel .= ' · '.$firstNight->room->number;
        }

        if ($firstNight instanceof UnitNight && $firstNight->bed !== null) {
            $roomLabel .= ' · '.$firstNight->bed->label;
        }

        $total = BigDecimal::zero();

        foreach ($unit->nights as $night) {
            $total = $total->plus(BigDecimal::of($night->amount));
        }

        $nightTotal = $total->toScale(2, RoundingMode::HalfUp);
        $avgPerNight = $nightTotal->dividedBy($nightsCount, 2, RoundingMode::HalfUp);

        $guestCount = sprintf(
            '%d %s%s',
            $unit->adults,
            trans_choice('adult|adults', $unit->adults),
            $unit->children > 0 ? ', '.$unit->children.' '.trans_choice('child|children', $unit->children) : '',
        );

        $visible = RegistrationCardFieldSetting::query()
            ->where('property_id', $property->id)
            ->where('visibility', '!=', FieldVisibility::Hidden->value)
            ->get()->mapWithKeys(static fn (RegistrationCardFieldSetting $setting): array => [$setting->field->value => true])->all();

        return array_intersect_key([
            'booking_number' => $reservation->reference,
            'check_in' => $unit->arrival_date->format('d M Y').', '.$checkInTime,
            'check_out' => $unit->departure_date->format('d M Y').', '.$checkOutTime,
            'nights' => (string) $nightsCount,
            'guest_count' => $guestCount,
            'room' => $roomLabel,
            'rate_per_night' => "{$currency} {$avgPerNight}",
            'total_charges' => "{$currency} {$nightTotal}",
        ], $visible);
    }
}
