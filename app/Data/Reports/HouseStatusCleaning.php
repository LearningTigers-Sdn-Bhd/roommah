<?php

declare(strict_types=1);

namespace App\Data\Reports;

use Spatie\LaravelData\Data;

/** The cleaning shown on a tile, with IN and OUT in the property's time zone. */
final class HouseStatusCleaning extends Data
{
    public function __construct(
        public int $id,
        public int $housekeeperId,
        public string $housekeeper,
        public string $inTime,
        public ?string $outTime,
        public string $date,
        public ?string $outDate,
    ) {}

    public function text(): string
    {
        return $this->housekeeper.' '.$this->inTime.'-'.($this->outTime ?? '');
    }
}
