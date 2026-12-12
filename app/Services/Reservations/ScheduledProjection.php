<?php

declare(strict_types=1);

namespace App\Services\Reservations;

use App\Data\Folio\FolioRowData;
use App\Models\Catalogues\TransactionCode;
use Brick\Math\BigDecimal;

/**
 * Result of calculating unposted scheduled charges for a reservation.
 */
final readonly class ScheduledProjection
{
    /**
     * @param  list<array{target: int|null, unit: int, date: string, code: TransactionCode, follows?: TransactionCode|null, rows: list<FolioRowData>, guestTax?: true, parentRow?: FolioRowData, parentTarget?: int|null}>  $blocks
     * @param  list<array{code: string, message: string, unit_id: int|null, source_key: string|null}>  $problems
     */
    public function __construct(
        public array $blocks,
        public bool $incomplete,
        public array $problems,
    ) {}

    public function total(): string
    {
        $sum = BigDecimal::zero();

        foreach ($this->blocks as $block) {
            foreach ($block['rows'] as $row) {
                $sum = $sum->plus($row->amount);
            }
        }

        return (string) $sum->toScale(2);
    }

    public function totalForFolio(?int $folioId, ?int $unitId): string
    {
        $sum = BigDecimal::zero();

        foreach ($this->blocks as $block) {
            $matches = $folioId === null
                ? ($block['target'] === null && $block['unit'] === $unitId)
                : ($block['target'] === $folioId);

            if (! $matches) {
                continue;
            }

            foreach ($block['rows'] as $row) {
                $sum = $sum->plus($row->amount);
            }
        }

        return (string) $sum->toScale(2);
    }
}
