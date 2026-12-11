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
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use LogicException;

final class RoomBlockRequest extends FormRequest
{
    public const int MAX_ROOMS = 200;

    /** @var Collection<int, Room> */
    private Collection $resolvedRooms;

    private ?Bed $resolvedBed = null;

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
                'room_ids' => ['bail', 'required', 'list', 'min:1', 'max:'.self::MAX_ROOMS],
                'room_ids.*' => ['bail', 'integer', 'regex:/\A[1-9][0-9]{0,17}\z/', 'distinct'],
                'bed_id' => ['bail', 'nullable', 'integer', 'regex:/\A[1-9][0-9]{0,17}\z/'],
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
            'room_ids.required' => __('Choose at least one room.'),
            'room_ids.max' => __('Block at most :count rooms at a time.', ['count' => self::MAX_ROOMS]),
            'reason.required' => __('Choose a reason for the block.'),
        ];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return $this->route('roomBlock') instanceof RoomBlock ? [] : [$this->validateUnits(...)];
    }

    /** @return Collection<int, Room> */
    public function rooms(): Collection
    {
        return $this->resolvedRooms;
    }

    public function bed(): ?Bed
    {
        return $this->resolvedBed;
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

    private function validateUnits(Validator $validator): void
    {
        if ($validator->errors()->has('room_ids') || $validator->errors()->has('room_ids.*')) {
            return;
        }

        $ids = array_map(intval(...), (array) $validator->getData()['room_ids']);
        $this->resolvedRooms = $this->property()->rooms()
            ->whereIn('id', $ids)
            ->ordered()
            ->get();

        abort_if($this->resolvedRooms->count() !== count($ids), 404);

        $bedId = $validator->getData()['bed_id'] ?? null;

        if ($this->resolvedRooms->count() === 1) {
            $room = $this->resolvedRooms->firstOrFail();

            if ($room->archived_at !== null) {
                $validator->errors()->add('room_ids', __('Choose active rooms. Restore an archived room before blocking it.'));
            }

            if ($bedId !== null && ! $validator->errors()->has('bed_id')) {
                $this->validateBed($validator, $room, (int) $bedId);
            }
        } elseif ($bedId !== null && ! $validator->errors()->has('bed_id')) {
            $validator->errors()->add('bed_id', __('Choose one room to block a bed. With several rooms, each is blocked as a whole.'));
        }
    }

    private function validateBed(Validator $validator, Room $room, int $bedId): void
    {
        $this->resolvedBed = $room->beds()->active()->find($bedId);

        if ($this->resolvedBed === null) {
            $validator->errors()->add('bed_id', __('Choose an active bed in the chosen room.'));
        }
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
