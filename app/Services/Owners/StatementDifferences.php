<?php

declare(strict_types=1);

namespace App\Services\Owners;

use App\Enums\Owners\OwnerRevenueBase;
use App\Enums\Owners\OwnerStatementRowStatus;
use App\Enums\Owners\OwnerStatementStatus;
use App\Models\Owners\OwnerStatement;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/**
 * Compares today's calculation with an issued statement, and names where the statement stands.
 */
final class StatementDifferences
{
    /**
     * What changed since the statement was issued, or null when revenue, costs and the owner amount are the same.
     *
     * @return array{revenue: string, costs: string, ownerAmount: string}|null
     */
    public static function between(StatementFigures $figures, OwnerStatement $issued): ?array
    {
        $revenue = BigDecimal::of($figures->revenue)->minus($issued->total_revenue);
        $costs = BigDecimal::of($figures->costs)->minus($issued->total_costs);
        $owner = BigDecimal::of($figures->ownerAmount)->minus($issued->owner_amount);

        if ($revenue->isZero() && $costs->isZero() && $owner->isZero() && $figures->revenueBase === $issued->revenue_base) {
            return null;
        }

        return ['revenue' => (string) $revenue, 'costs' => (string) $costs, 'ownerAmount' => (string) $owner];
    }

    /**
     * @param  array{revenue: string, costs: string, ownerAmount: string}|null  $differences
     */
    public static function status(CarbonImmutable $month, CarbonImmutable $businessDate, ?OwnerStatement $latest, ?array $differences): OwnerStatementRowStatus
    {
        return match (true) {
            $latest?->status === OwnerStatementStatus::Issued && $differences !== null => OwnerStatementRowStatus::OutOfDate,
            $latest?->status === OwnerStatementStatus::Issued => OwnerStatementRowStatus::Issued,
            ! OwnerStatementMonth::isCompleted($month, $businessDate) => OwnerStatementRowStatus::InProgress,
            $latest?->status === OwnerStatementStatus::Voided => OwnerStatementRowStatus::Voided,
            default => OwnerStatementRowStatus::NotIssued,
        };
    }

    public static function baseOf(OwnerStatement $statement): OwnerRevenueBase
    {
        return $statement->revenue_base;
    }
}
