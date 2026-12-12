<?php

declare(strict_types=1);

namespace App\Http\Requests\Reservations;

use App\Enums\Rooms\SellUnit;
use App\Models\Property\Property;
use App\Models\Reservations\BookingSource;
use App\Models\Rooms\RoomType;
use Illuminate\Validation\Validator;

/**
 * Validation rules and occupancy/walk-in checks for the lines section of StoreBookingRequest.
 */
final class BookingLineRules
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'lines' => ['required', 'array', 'list', 'min:1', 'max:20'],
            'lines.*.room_type_id' => ['required', 'integer', 'min:1'],
            'lines.*.rate_plan_id' => ['required', 'integer', 'min:1'],
            'lines.*.adults' => ['required', 'integer', 'min:1', 'max:99'],
            'lines.*.child_ages' => ['nullable', 'array', 'max:20'],
            'lines.*.child_ages.*' => ['required', 'integer', 'between:0,17'],
            'lines.*.beds' => ['nullable', 'integer', 'min:1', 'max:99'],
            'lines.*.hours' => ['nullable', 'integer', 'between:1,24'],
            'lines.*.discount_id' => ['nullable', 'integer', 'min:1'],
            'lines.*.override_total' => ['nullable', 'string', 'regex:/^\d+(\.\d{1,2})?$/'],
            'lines.*.override_reason' => ['nullable', 'string', 'max:500'],
            'lines.*.restriction_override_reason' => ['nullable', 'string', 'max:500'],
            'lines.*.add_ons' => ['nullable', 'array', 'max:20'],
            'lines.*.add_ons.*.charge_item_id' => ['required', 'integer', 'min:1'],
            'lines.*.add_ons.*.quantity' => ['nullable', 'integer', 'min:1', 'max:999'],
            'lines.*.add_ons.*.unit_amount' => ['nullable', 'string', 'regex:/^\d+(\.\d{1,2})?$/'],
            'lines.*.add_ons.*.service_date' => ['nullable', 'date_format:Y-m-d'],
            'lines.*.room_id' => ['nullable', 'integer', 'min:1'],
            'lines.*.bed_ids' => ['nullable', 'array', 'max:99'],
            'lines.*.bed_ids.*' => ['nullable', 'integer', 'min:1'],
            'lines.*.whole_room_id' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /**
     * @param  array<int|string, mixed>  $lines
     */
    public function validateLines(Validator $validator, Property $property, ?BookingSource $source, array $lines): void
    {
        $roomTypes = RoomType::query()
            ->where('property_id', $property->id)
            ->get(['id', 'sell_unit', 'max_adults', 'max_children'])
            ->keyBy('id');

        foreach ($lines as $index => $line) {
            if (! is_array($line)) {
                continue;
            }

            $roomTypeId = filter_var($line['room_type_id'] ?? null, FILTER_VALIDATE_INT);
            $roomType = $roomTypeId === false ? null : $roomTypes->get($roomTypeId);

            if ($roomType === null || $roomType->sell_unit === SellUnit::Bed) {
                continue;
            }

            if ((int) ($line['adults'] ?? 0) > $roomType->max_adults) {
                $validator->errors()->add("lines.{$index}.adults", __('This room type takes up to :max adults.', ['max' => $roomType->max_adults]));
            }

            if (is_array($line['child_ages'] ?? null) && count($line['child_ages']) > $roomType->max_children) {
                $validator->errors()->add("lines.{$index}.child_ages", __('This room type takes up to :max children.', ['max' => $roomType->max_children]));
            }
        }

        if ($validator->errors()->isNotEmpty() || ! $source?->type->isWalkIn()) {
            return;
        }

        foreach ($lines as $index => $line) {
            if (! is_array($line)) {
                continue;
            }

            $roomTypeId = filter_var($line['room_type_id'] ?? null, FILTER_VALIDATE_INT);
            $isBed = $roomTypeId !== false && $roomTypes->get($roomTypeId)?->sell_unit === SellUnit::Bed;

            if ($isBed && ! empty($line['whole_room_id'])) {
                continue;
            }

            if ($isBed) {
                $beds = max(1, (int) ($line['beds'] ?? 1));

                for ($bed = 0; $bed < $beds; $bed++) {
                    if (empty($line['bed_ids'][$bed])) {
                        $validator->errors()->add("lines.{$index}.bed_ids.{$bed}", __('Select a bed.'));
                    }
                }
            } elseif (empty($line['room_id'])) {
                $validator->errors()->add("lines.{$index}.room_id", __('Select a room.'));
            }
        }
    }
}
