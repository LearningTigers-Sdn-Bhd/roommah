<?php

declare(strict_types=1);

namespace App\Http\Requests\Rooms;

use App\Enums\Rooms\HousekeepingStatus;
use App\Models\Rooms\RoomBlock;
use App\Services\BusinessDates\PropertyBusinessDate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The room status for a bulk end of blocks. Required when an in-progress block is a whole-room
 * block; the Action skips the status for bed blocks.
 */
final class BulkEndRoomBlocksRequest extends BulkRoomBlocksRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'status' => [
                'bail',
                'nullable',
                'string',
                Rule::enum(HousekeepingStatus::class)->only([
                    HousekeepingStatus::Dirty,
                    HousekeepingStatus::Clean,
                ]),
            ],
        ];
    }

    protected function validateSelection(Validator $validator): void
    {
        if (isset($validator->getData()['status']) || $validator->errors()->has('status')) {
            return;
        }

        $today = app(PropertyBusinessDate::class)->date($this->property());
        $needsStatus = $this->blocks()->contains(static fn (RoomBlock $block): bool => $block->bed_id === null
            && $block->completed_at === null
            && $block->starts_on->lessThanOrEqualTo($today)
            && $block->ends_on->greaterThanOrEqualTo($today));

        if ($needsStatus) {
            $validator->errors()->add('status', __('Choose whether the rooms are Dirty or Clean.'));
        }
    }

    public function status(): ?HousekeepingStatus
    {
        $status = $this->validated('status');

        return is_string($status) ? HousekeepingStatus::tryFrom($status) : null;
    }
}
