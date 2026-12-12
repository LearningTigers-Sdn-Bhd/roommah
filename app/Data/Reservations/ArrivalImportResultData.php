<?php

declare(strict_types=1);

namespace App\Data\Reservations;

final readonly class ArrivalImportResultData
{
    /**
     * @param  list<int>  $reservationIds
     * @param  list<string>  $references
     */
    public function __construct(
        public int $createdCount,
        public int $skippedCount,
        public int $alreadyImportedCount,
        public array $reservationIds,
        public array $references,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'created_count' => $this->createdCount,
            'skipped_count' => $this->skippedCount,
            'already_imported_count' => $this->alreadyImportedCount,
            'reservation_ids' => $this->reservationIds,
            'references' => $this->references,
        ];
    }
}
