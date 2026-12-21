<?php

declare(strict_types=1);

namespace App\Data\Reports;

use Spatie\LaravelData\Data;

/**
 * One tile of the House status report: a room on the date and the group it belongs to. `kind` (out, in, move_out,
 * move_in, occ, management) sets its colour. The rows keep their group order, so the headers do not sort.
 */
final class HouseStatusRow extends Data implements ReportRow
{
    /**
     * @param  list<string>  $warnings
     * @param  list<string>  $flags  Housekeeping items in the room, and TL for a tour leader.
     */
    public function __construct(
        public string $key,
        public string $group,
        public string $groupKey,
        public string $kind,
        public string $room,
        public string $label,
        public string $type,
        public int $pax,
        public array $flags = [],
        public string $remark = '',
        public ?int $roomId = null,
        public ?int $assigneeId = null,
        public bool $warning = false,
        public bool $checkedOut = false,
        public ?HouseStatusCleaning $cleaning = null,
        public array $warnings = [],
    ) {}

    /** @return list<string> */
    public function exportFlags(): array
    {
        $labels = array_map(static fn (string $warning): string => match ($warning) {
            'dnd' => __('Do not disturb'),
            'priority' => __('Priority'),
            'maintenance' => __('Needs maintenance'),
            default => $warning,
        }, $this->warnings);

        return [...$labels, ...$this->flags];
    }

    /**
     * @return array<string, string>
     */
    public function cells(): array
    {
        return [
            'group' => $this->group,
            'room' => $this->room,
            'label' => $this->label,
            'type' => $this->type,
            'pax' => $this->pax === 0 ? '' : 'X'.$this->pax,
            'flags' => implode(', ', $this->exportFlags()),
            'remark' => $this->remark,
            'cleaning' => $this->cleaning?->text() ?? '',
        ];
    }

    /**
     * @return array<string, int|float|string>
     */
    public function values(): array
    {
        return [...$this->cells(), 'pax' => $this->pax];
    }
}
