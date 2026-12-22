<?php

declare(strict_types=1);

namespace App\Data\Guests;

use Brick\Math\BigDecimal;
use Carbon\CarbonInterface;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * The stay figures shown beside a guest's profile.
 */
#[TypeScript]
final class GuestStaySummaryData extends Data
{
    public function __construct(
        public int $stays,
        public int $staysLastYear,
        public int $nights,
        public int $dayUses,
        public string $spend,
        public ?string $lastVisit,
        public bool $inHouse,
        public ?string $source,
        public ?string $sourceKind,
    ) {}

    /**
     * @param  list<GuestStayData>  $stays  newest arrival first
     * @param  CarbonInterface  $since  The property's today minus one year.
     */
    public static function fromStays(array $stays, CarbonInterface $since): self
    {
        $rows = collect($stays);
        $latest = $rows->first();

        return new self(
            stays: $rows->count(),
            staysLastYear: $rows->where('departureDate', '>=', $since->toDateString())->count(),
            nights: (int) $rows->sum('nights'),
            dayUses: $rows->where('isDayUse', true)->count(),
            spend: (string) $rows->reduce(
                static fn (BigDecimal $total, GuestStayData $stay): BigDecimal => $total->plus($stay->spend ?? '0'),
                BigDecimal::zero(),
            )->toScale(2),
            lastVisit: $rows->where('isCheckedOut', true)->max('departureDate'),
            inHouse: $rows->contains('isInHouse', true),
            source: $latest?->source,
            sourceKind: $latest?->sourceKind,
        );
    }
}
