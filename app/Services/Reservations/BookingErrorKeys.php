<?php

declare(strict_types=1);

namespace App\Services\Reservations;

use App\Actions\Reservations\AddOnResult;
use App\Actions\Reservations\AttachGuestResult;
use App\Actions\Reservations\BookingResult;
use App\Actions\Reservations\ReservationResult;

/**
 * Turns a CreateBooking refusal into positional form error keys (lines.N.*, guests.N.*, form).
 */
final class BookingErrorKeys
{
    private const array LINE_FIELDS = [
        'room_type_id',
        'rate_plan_id',
        'adults',
        'child_ages',
        'discount_id',
        'override_total',
        'override_reason',
        'restriction_override_reason',
        'start_time',
        'hours',
        'room_id',
        'whole_room_id',
    ];

    private const array ADD_ON_FIELDS = ['charge_item_id', 'quantity', 'unit_amount', 'service_date'];

    public function __construct(private ReservationRefusals $refusals) {}

    /**
     * @param  list<int>  $unitsPerLine
     * @return array<string, string>
     */
    public function errors(BookingResult $result, array $unitsPerLine, bool $canOverrideRestrictions): array
    {
        $errors = $this->refusals->errors((string) $result->refusal, $result->date, $canOverrideRestrictions);
        $field = (string) array_key_first($errors);
        $message = $errors[$field];

        if (in_array($field, ['arrival_date', 'departure_date', 'booking_source_id', 'company_id', 'sales_person_id', 'market_segment_id'], true)) {
            return [$field => $message];
        }

        if ($result->guestIndex !== null || in_array($result->refusal, [ReservationResult::REFUSAL_BOOKER_NOT_FOUND, BookingResult::REFUSAL_BOOKER_REQUIRED], true)) {
            return ['guests.'.($result->guestIndex ?? 0).'.'.$this->guestField($result->refusal, $field) => $message];
        }

        if ($field === ReservationRefusals::FORM) {
            return [$field => $message];
        }

        if ($result->unitIndex !== null && ($field === 'room_id' || $field === 'bed_id')) {
            [$line, $bed] = $this->positionOf($result->unitIndex, $unitsPerLine);

            return $field === 'room_id'
                ? ["lines.{$line}.room_id" => $message]
                : ["lines.{$line}.bed_ids.{$bed}" => $message];
        }

        if ($result->lineIndex !== null && in_array($field, self::LINE_FIELDS, true)) {
            return ["lines.{$result->lineIndex}.{$field}" => $message];
        }

        if ($result->lineIndex !== null && in_array($field, self::ADD_ON_FIELDS, true)) {
            return ["lines.{$result->lineIndex}.add_ons" => $message];
        }

        return [ReservationRefusals::FORM => $message];
    }

    private function guestField(?string $refusal, string $field): string
    {
        return match ($refusal) {
            BookingResult::REFUSAL_GUEST_NAME_REQUIRED => 'full_name',
            AttachGuestResult::REFUSAL_BED_UNIT_FULL,
            AttachGuestResult::REFUSAL_UNIT_FULL,
            AddOnResult::REFUSAL_UNIT_NOT_OPEN,
            BookingResult::REFUSAL_UNIT_NOT_FOUND => 'stays_in',
            default => $field === 'form' ? 'stays_in' : 'guest_id',
        };
    }

    /**
     * @param  list<int>  $unitsPerLine
     * @return array{0: int, 1: int}
     */
    private function positionOf(int $unitIndex, array $unitsPerLine): array
    {
        foreach ($unitsPerLine as $line => $units) {
            if ($unitIndex < $units) {
                return [$line, $unitIndex];
            }

            $unitIndex -= $units;
        }

        return [max(0, count($unitsPerLine) - 1), 0];
    }
}
