<?php

declare(strict_types=1);

namespace App\Http\Requests\Rooms;

use App\Enums\Rooms\RoomBlockReason;
use App\Models\Property\Property;
use App\Models\Rooms\Bed;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomBlock;
use App\Services\BusinessDates\PropertyBusinessDate;
use App\Services\Rooms\RoomBlockNights;
use App\Support\Input;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use LogicException;

final class RoomBlockRequest extends FormRequest
{
    private ?Room $resolvedRoom = null;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'notes' => Input::optionalText($this->input('notes')),
            'bed_id' => $this->input('bed_id') === '' ? null : $this->input('bed_id'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $property = $this->property();
        $current = $this->route('roomBlock');
        $current = $current instanceof RoomBlock ? $current : null;
        $today = app(PropertyBusinessDate::class)->date($property);

        $startsOn = $this->parsedStart();
        $startsOnRules = ['bail', 'required', 'date_format:Y-m-d'];

        if ($current instanceof RoomBlock && $current->starts_on->lessThanOrEqualTo($today)) {
            $startsOnRules[] = Rule::in([$current->starts_on->toDateString()]);
        } else {
            $startsOnRules[] = 'after_or_equal:'.$today->toDateString();
        }

        $endRules = [
            'bail', 'required', 'date_format:Y-m-d',
            'after_or_equal:'.$today->toDateString(),
            'before_or_equal:'.($startsOn ?? $today)->addDays(RoomBlockNights::MAX_NIGHTS - 1)->toDateString(),
        ];

        if ($startsOn !== null) {
            $endRules[] = 'after_or_equal:'.$startsOn->toDateString();
        }

        return [
            ...($current instanceof RoomBlock ? [] : [
                'room_ids' => ['bail', 'required', 'list', 'size:1', $this->roomsRule($property)],
                'room_ids.*' => ['bail', 'integer', 'distinct'],
                'bed_id' => ['nullable', 'integer', $this->bedRule($property)],
            ]),
            'reason' => ['bail', 'required', 'string', Rule::enum(RoomBlockReason::class)],
            'starts_on' => $startsOnRules,
            'ends_on' => $endRules,
            'notes' => [
                'sometimes', 'nullable', 'string', 'max:500',
                Rule::requiredIf($this->input('reason') === RoomBlockReason::Other->value),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'starts_on.in' => __('A block that has started keeps its first night. Change the last night or end the block.'),
            'starts_on.after_or_equal' => __('The first night cannot be in the past. Pick today or later.'),
            'ends_on.after_or_equal' => __('The last night must be today or later, and not before the first night.'),
            'ends_on.before_or_equal' => __('A block can cover at most :count nights. Pick a shorter range.', ['count' => RoomBlockNights::MAX_NIGHTS]),
            'notes.required' => __('Add a note when the reason is Other.'),
            'room_ids.required' => __('Choose a room.'),
            'room_ids.size' => __('Choose one room to block a bed.'),
            'reason.required' => __('Choose a reason for the block.'),
        ];
    }

    /**
     * The single room chosen on create.
     */
    public function room(): Room
    {
        if ($this->resolvedRoom instanceof Room) {
            return $this->resolvedRoom;
        }

        /** @var list<int> $ids */
        $ids = array_values(array_map(intval(...), (array) $this->validated('room_ids')));

        return $this->resolvedRoom = $this->property()->rooms()->findOrFail($ids[0] ?? 0);
    }

    public function bed(): ?Bed
    {
        $bedId = $this->validated('bed_id');

        if ($bedId === null) {
            return null;
        }

        return Bed::query()
            ->where('room_id', $this->room()->id)
            ->findOrFail((int) $bedId);
    }

    /**
     * @return array{reason: string, starts_on: string, ends_on: string, notes: string|null}
     */
    public function blockAttributes(): array
    {
        return [
            'reason' => (string) $this->validated('reason'),
            'starts_on' => (string) $this->validated('starts_on'),
            'ends_on' => (string) $this->validated('ends_on'),
            'notes' => $this->validated('notes'),
        ];
    }

    /**
     * All chosen rooms must be active rooms of this property. An id from another property is a
     * tampered request, so it answers 404; an archived room is a field error.
     */
    private function roomsRule(Property $property): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($property): void {
            $ids = $this->integerIds((array) $value);

            if ($ids === null) {
                // The per-item rule reports the bad entry.
                return;
            }

            $rooms = Room::query()
                ->whereIn('id', $ids)
                ->where('property_id', $property->id)
                ->get(['id', 'archived_at']);

            if ($rooms->count() !== count($ids)) {
                abort(404);
            }

            if ($rooms->contains(static fn (Room $room): bool => $room->archived_at !== null)) {
                $fail(__('Choose active rooms. Restore an archived room before blocking it.'));
            }
        };
    }

    /**
     * A bed may be chosen only with one room, and it must be an active bed of that room.
     */
    private function bedRule(Property $property): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($property): void {
            $roomIds = $this->integerIds((array) $this->input('room_ids'));

            if ($roomIds === null || $roomIds === []) {
                return;
            }

            if (count($roomIds) !== 1) {
                $fail(__('Choose one room to block a bed. With several rooms, each is blocked as a whole.'));

                return;
            }

            $bedId = $this->integerIds([$value]);

            if ($bedId === null || $bedId === []) {
                return;
            }

            $exists = Bed::query()
                ->whereKey($bedId[0])
                ->where('room_id', $roomIds[0])
                ->whereNull('archived_at')
                ->whereHas('room', static fn ($query) => $query->where('property_id', $property->id))
                ->exists();

            if (! $exists) {
                $fail(__('Choose an active bed in the chosen room.'));
            }
        };
    }

    /**
     * @param  array<mixed>  $values
     * @return list<int>|null Null when one entry is not a small non-negative integer.
     */
    private function integerIds(array $values): ?array
    {
        $ids = [];

        foreach ($values as $value) {
            if (is_int($value)) {
                $ids[] = $value;

                continue;
            }

            if (is_string($value) && preg_match('/^[0-9]{1,18}$/', $value) === 1) {
                $ids[] = (int) $value;

                continue;
            }

            return null;
        }

        return $ids;
    }

    private function parsedStart(): ?CarbonImmutable
    {
        $value = $this->input('starts_on');

        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }

        $date = CarbonImmutable::createFromFormat('!Y-m-d', $value);

        return $date instanceof CarbonImmutable && $date->format('Y-m-d') === $value ? $date : null;
    }

    private function property(): Property
    {
        $property = $this->route('property');

        if (! $property instanceof Property) {
            throw new LogicException('The property route binding is missing.');
        }

        return $property;
    }
}
