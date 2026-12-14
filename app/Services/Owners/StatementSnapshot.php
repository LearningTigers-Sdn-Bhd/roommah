<?php

declare(strict_types=1);

namespace App\Services\Owners;

use App\Models\Owners\UnitOwner;
use App\Models\Property\Property;

/**
 * The frozen document of an issued statement. It holds only the owner's own units, their own cost lines and the share:
 * never the operator amount, other owners, the cost pool, guests or bookings.
 *
 * @phpstan-type SnapshotCost array{name: string, category: string, amount: string}
 * @phpstan-type SnapshotLine array{room_number: string, room_type: string, owned_from: string, owned_to: string, nights: int, revenue: string, costs: list<SnapshotCost>, costs_total: string, net: string, share_percent: string, owner_amount: string}
 * @phpstan-type Snapshot array{version: int, property: array{name: string, code: string}, owner: array{name: string, kind: string}, month: string, currency: string, revenue_base: string, lines: list<SnapshotLine>, totals: array{revenue: string, costs: string, net: string, owner_amount: string}}
 */
final class StatementSnapshot
{
    /**
     * @return Snapshot
     */
    public static function build(Property $property, UnitOwner $owner, StatementFigures $figures, string $currency): array
    {
        return [
            'version' => 1,
            'property' => ['name' => $property->name, 'code' => $property->code],
            'owner' => ['name' => $owner->name, 'kind' => $owner->kind->value],
            'month' => $figures->month->toDateString(),
            'currency' => $currency,
            'revenue_base' => $figures->revenueBase->value,
            'lines' => array_map(static fn (StatementLineFigures $line): array => [
                'room_number' => $line->roomNumber,
                'room_type' => $line->roomTypeName,
                'owned_from' => $line->ownedFrom->toDateString(),
                'owned_to' => $line->ownedTo->toDateString(),
                'nights' => $line->nights,
                'revenue' => $line->revenue,
                'costs' => array_map(static fn (array $cost): array => [
                    'name' => $cost['name'],
                    'category' => $cost['category']->value,
                    'amount' => $cost['amount'],
                ], $line->costs),
                'costs_total' => $line->costsTotal,
                'net' => $line->net,
                'share_percent' => $line->sharePercent,
                'owner_amount' => $line->ownerAmount,
            ], $figures->lines),
            'totals' => ['revenue' => $figures->revenue, 'costs' => $figures->costs, 'net' => $figures->net, 'owner_amount' => $figures->ownerAmount],
        ];
    }
}
