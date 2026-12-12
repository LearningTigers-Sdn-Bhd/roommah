<?php

declare(strict_types=1);

namespace App\Services\Reservations;

use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\Reservations\UnitNight;
use App\Services\Folio\NightQuote;
use Brick\Money\Money;

final readonly class PlannedNightPrice
{
    /**
     * @param  list<FolioLine>  $liveLines
     * @param  array<string, Folio|null>  $targets
     */
    public function __construct(
        public UnitNight $night,
        public bool $charged,
        public array $liveLines,
        public NightQuote $quote,
        public ?string $fixKey,
        public array $targets,
        public Money $oldTotal,
        public Money $newTotal,
    ) {}
}
