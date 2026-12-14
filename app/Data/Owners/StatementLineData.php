<?php

declare(strict_types=1);

namespace App\Data\Owners;

use App\Services\Owners\StatementSnapshot;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One unit of a statement, as the owner sees it. A negative owner amount reads as "due from owner" on the page.
 *
 * @phpstan-import-type SnapshotLine from StatementSnapshot
 */
#[TypeScript]
final class StatementLineData extends Data
{
    /**
     * @param  list<StatementCostData>  $costs
     */
    public function __construct(
        public string $roomNumber,
        public string $roomTypeName,
        public string $ownedFrom,
        public string $ownedTo,
        public int $nights,
        public string $revenue,
        public array $costs,
        public string $costsTotal,
        public string $net,
        public string $sharePercent,
        public string $ownerAmount,
    ) {}

    /**
     * @param  SnapshotLine  $line
     */
    public static function fromSnapshot(array $line): self
    {
        return new self(
            roomNumber: $line['room_number'],
            roomTypeName: $line['room_type'],
            ownedFrom: $line['owned_from'],
            ownedTo: $line['owned_to'],
            nights: $line['nights'],
            revenue: $line['revenue'],
            costs: array_map(static fn (array $cost): StatementCostData => new StatementCostData($cost['name'], $cost['category'], $cost['amount']), $line['costs']),
            costsTotal: $line['costs_total'],
            net: $line['net'],
            sharePercent: $line['share_percent'],
            ownerAmount: $line['owner_amount'],
        );
    }
}
