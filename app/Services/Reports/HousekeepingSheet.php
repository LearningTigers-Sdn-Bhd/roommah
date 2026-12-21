<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Data\Reports\ReportLayoutColumnData;
use App\Data\Reports\ReportLayoutData;
use App\Data\Reports\ReportRow;
use App\Enums\Reports\ColumnAlign;
use App\Enums\Reports\PageOrientation;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\Housekeeping\HousekeepingBoardBuilder;

/**
 * The board as spreadsheet rows. Same builder as the screen, so the same privacy rules apply.
 */
final class HousekeepingSheet
{
    private const COLUMNS = [
        'room' => 'Room', 'type' => 'Type', 'status' => 'Status', 'stay' => 'Stay', 'guest' => 'Guest',
        'pax' => 'Pax', 'housekeeper' => 'Housekeeper', 'flags' => 'Flags', 'remark' => 'Remark',
    ];

    public function __construct(private readonly HousekeepingBoardBuilder $board) {}

    public function layout(): ReportLayoutData
    {
        return new ReportLayoutData(PageOrientation::Landscape, array_map(
            static fn (string $key, string $label): ReportLayoutColumnData => new ReportLayoutColumnData($key, __($label), ColumnAlign::Left, true, ColumnAlign::Left),
            array_keys(self::COLUMNS),
            array_values(self::COLUMNS),
        ));
    }

    /**
     * @param  list<int>  $roomIds  Empty means every room.
     * @return list<ReportRow>
     */
    public function rows(Property $property, User $viewer, array $roomIds = []): array
    {
        $rooms = $this->board->build($property, $viewer, $roomIds)['rooms'];

        return array_map(static function (array $room): ReportRow {
            $values = [
                'room' => (string) $room['number'],
                'type' => (string) $room['room_type_name'],
                'status' => ucfirst(str_replace('_', ' ', (string) $room['status'])),
                'stay' => ucfirst(str_replace('_', ' ', (string) $room['stay'])),
                'guest' => (string) $room['guest_name'],
                'pax' => $room['adults'] + $room['children'] > 0 ? $room['adults'].'/'.$room['children'] : '',
                'housekeeper' => (string) $room['assignee_name'],
                'flags' => implode(', ', array_filter([
                    $room['is_priority'] ? 'Priority' : null,
                    $room['do_not_disturb'] ? 'DND' : null,
                    $room['needs_maintenance'] ? 'Maintenance' : null,
                ])),
                'remark' => (string) $room['remark'],
            ];

            return new class($room['room_id'], $values) implements ReportRow
            {
                /** @param array<string, string> $data */
                public function __construct(public readonly int|string $key, private readonly array $data) {}

                public function cells(): array
                {
                    return $this->data;
                }

                public function values(): array
                {
                    return $this->data;
                }
            };
        }, $rooms);
    }
}
