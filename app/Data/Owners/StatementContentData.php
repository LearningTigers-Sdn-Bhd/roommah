<?php

declare(strict_types=1);

namespace App\Data\Owners;

use App\Enums\Owners\OwnerRevenueBase;
use App\Services\Owners\StatementSnapshot;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * What an owner may read of a statement: their own units and figures. It has no operator amount, other owner, cost
 * pool, guest or booking, so staff and portal pages share it safely.
 *
 * @phpstan-import-type Snapshot from StatementSnapshot
 */
#[TypeScript]
final class StatementContentData extends Data
{
    /**
     * @param  list<StatementLineData>  $lines
     */
    public function __construct(
        public string $ownerName,
        public string $propertyName,
        public string $month,
        public OwnerRevenueBase $revenueBase,
        public string $currency,
        public array $lines,
        public string $revenue,
        public string $costs,
        public string $net,
        public string $ownerAmount,
    ) {}

    /**
     * @param  Snapshot  $snapshot
     */
    public static function fromSnapshot(array $snapshot): self
    {
        return new self(
            ownerName: $snapshot['owner']['name'],
            propertyName: $snapshot['property']['name'],
            month: substr($snapshot['month'], 0, 7),
            revenueBase: OwnerRevenueBase::from($snapshot['revenue_base']),
            currency: $snapshot['currency'],
            lines: array_map(StatementLineData::fromSnapshot(...), $snapshot['lines']),
            revenue: $snapshot['totals']['revenue'],
            costs: $snapshot['totals']['costs'],
            net: $snapshot['totals']['net'],
            ownerAmount: $snapshot['totals']['owner_amount'],
        );
    }
}
