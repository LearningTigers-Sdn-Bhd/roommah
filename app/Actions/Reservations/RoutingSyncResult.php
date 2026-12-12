<?php

declare(strict_types=1);

namespace App\Actions\Reservations;

use App\Models\Folio\Folio;

final readonly class RoutingSyncResult
{
    /**
     * @param  list<int>  $unitsWithPostedRoomLines
     */
    public function __construct(
        public ?Folio $masterFolio,
        public bool $masterCreated,
        public int $rulesAdded,
        public int $rulesRemoved,
        public array $unitsWithPostedRoomLines = [],
    ) {}
}
