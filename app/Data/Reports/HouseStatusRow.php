<?php

declare(strict_types=1);

namespace App\Data\Reports;

use Spatie\LaravelData\Data;

/**
 * One tile of the House status report: the group it prints in, the room, its pax, its flags (TL, housekeeping remark)
 * and the remark. The rows keep their group order, so the headers do not sort.
 */
final class HouseStatusRow extends Data implements ReportRow
{
    public function __construct(
        public string $key,
        public string $group,
        public string $room,
        public string $type,
        public int $pax,
        public string $flags,
        public string $remark,
    ) {}

    /**
     * @return array<string, string>
     */
    public function cells(): array
    {
        return [
            'group' => $this->group,
            'room' => $this->room,
            'type' => $this->type,
            'pax' => 'X'.$this->pax,
            'flags' => $this->flags,
            'remark' => $this->remark,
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
