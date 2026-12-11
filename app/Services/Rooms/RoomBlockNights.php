<?php

declare(strict_types=1);

namespace App\Services\Rooms;

use App\Exceptions\ActionRefused;
use Carbon\CarbonImmutable;

/**
 * Parses and checks block nights. The format is checked before any date is parsed, and the
 * rules run inside the Actions after their locks.
 */
final class RoomBlockNights
{
    public const int MAX_NIGHTS = 365;

    /**
     * @throws ActionRefused When the value is not a real Y-m-d date.
     */
    public function parse(mixed $value): CarbonImmutable
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            throw ActionRefused::because(
                __('Pick the first and last night as calendar dates.'),
                'room_block_date_invalid',
            );
        }

        $date = CarbonImmutable::createFromFormat('!Y-m-d', $value);

        if (! $date instanceof CarbonImmutable || $date->format('Y-m-d') !== $value) {
            throw ActionRefused::because(
                __('That date does not exist. Pick a real date.'),
                'room_block_date_invalid',
            );
        }

        return $date;
    }

    /**
     * A new block starts today or later, ends on or after its first night, and covers at most
     * 365 nights.
     */
    public function checkNew(CarbonImmutable $start, CarbonImmutable $end, CarbonImmutable $today): void
    {
        if ($start->lessThan($today)) {
            throw ActionRefused::because(
                __('The first night cannot be in the past. Pick today or later.'),
                'room_block_in_past',
            );
        }

        $this->checkOrder($start, $end);
    }

    /**
     * An upcoming block may change both nights. A block that has started keeps its first night
     * and may only end today or later.
     */
    public function checkUpdate(
        CarbonImmutable $start,
        CarbonImmutable $end,
        CarbonImmutable $originalStart,
        CarbonImmutable $today,
    ): void {
        if ($originalStart->lessThanOrEqualTo($today)) {
            if (! $start->equalTo($originalStart)) {
                throw ActionRefused::because(
                    __('This block has started and keeps its first night. Change the last night or end the block.'),
                    'room_block_started',
                );
            }

            if ($end->lessThan($today)) {
                throw ActionRefused::because(
                    __('The last night must be today or later. End the block instead.'),
                    'room_block_end_in_past',
                );
            }
        } elseif ($start->lessThan($today)) {
            throw ActionRefused::because(
                __('The first night cannot be in the past. Pick today or later.'),
                'room_block_in_past',
            );
        }

        $this->checkOrder($start, $end);
    }

    private function checkOrder(CarbonImmutable $start, CarbonImmutable $end): void
    {
        if ($end->lessThan($start)) {
            throw ActionRefused::because(
                __('The last night cannot be before the first night.'),
                'room_block_dates_reversed',
            );
        }

        if ($start->diffInDays($end) + 1 > self::MAX_NIGHTS) {
            throw ActionRefused::because(
                __('A block can cover at most :count nights. Pick a shorter range.', ['count' => self::MAX_NIGHTS]),
                'room_block_too_long',
            );
        }
    }
}
