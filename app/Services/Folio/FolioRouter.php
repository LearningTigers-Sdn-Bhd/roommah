<?php

declare(strict_types=1);

namespace App\Services\Folio;

use App\Enums\Catalogues\SystemTransactionCode;
use App\Enums\Folio\FolioStatus;
use App\Enums\Folio\FolioType;
use App\Models\Catalogues\TransactionCode;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioRoutingRule;
use App\Services\Folio\Contracts\BillableUnit;
use Closure;

/**
 * Selects the target folio for a charge using routing precedence:
 * code (4) > category (2) > all (0), with +1 for a unit-specific rule over an all-units rule.
 * Follows one rule and stops (no chains). Falls back to the unit's own Unit folio (or null if none yet).
 */
final class FolioRouter
{
    public function targetFor(BillableUnit $unit, TransactionCode $code, ?TransactionCode $follows = null): ?Folio
    {
        $rule = FolioRoutingRule::query()
            ->where('reservation_id', $unit->unitReservationId())
            ->whereHas('reservation', static fn ($query) => $query->where('property_id', $unit->unitPropertyId()))
            ->where(static fn ($query) => $query->whereNull('reservation_unit_id')->orWhere('reservation_unit_id', $unit->unitId()))
            ->where(static fn ($query) => $query->whereNull('transaction_code_id')->orWhere('transaction_code_id', $code->id))
            ->where(static fn ($query) => $query->whereNull('category')->orWhere('category', $code->category->value))
            ->with('targetFolio')
            ->get()
            ->sortByDesc(fn (FolioRoutingRule $rule): int => $this->specificity($rule))
            ->first();

        if ($rule === null && $follows !== null) {
            return $this->targetFor($unit, $follows);
        }

        return $rule !== null ? $rule->targetFolio : $this->unitFolio($unit);
    }

    public function roomChargesGoToMaster(BillableUnit $unit): bool
    {
        return $this->roomChargesMasterFolio($unit) !== null;
    }

    public function roomChargesMasterFolio(BillableUnit $unit): ?Folio
    {
        $roomCode = TransactionCode::query()
            ->where('property_id', $unit->unitPropertyId())
            ->where('system_key', SystemTransactionCode::RoomRevenue->value)
            ->first();

        $target = $roomCode === null ? null : $this->targetFor($unit, $roomCode);

        return $target?->type === FolioType::Master ? $target : null;
    }

    public function unitFolio(BillableUnit $unit): ?Folio
    {
        return Folio::query()
            ->where('property_id', $unit->unitPropertyId())
            ->where('reservation_unit_id', $unit->unitId())
            ->where('type', FolioType::Unit->value)
            ->where('status', '!=', FolioStatus::Voided->value)
            ->oldest('id')
            ->first();
    }

    /**
     * Batch-loads routing rules and non-voided unit folios for one reservation and returns an in-memory resolver:
     * fn (int $unitId, TransactionCode $code, ?TransactionCode $follows = null): ?int
     *
     * @return Closure(int, TransactionCode, ?TransactionCode): ?int
     */
    public function resolverFor(int $propertyId, int $reservationId): Closure
    {
        $rules = FolioRoutingRule::query()
            ->where('reservation_id', $reservationId)
            ->whereHas('reservation', static fn ($q) => $q->where('property_id', $propertyId))
            ->get()
            ->sortByDesc(fn (FolioRoutingRule $rule): int => $this->specificity($rule))
            ->values();

        $unitFolios = Folio::query()
            ->where('property_id', $propertyId)
            ->where('reservation_id', $reservationId)
            ->where('type', FolioType::Unit->value)
            ->where('status', '!=', FolioStatus::Voided->value)
            ->orderBy('id')
            ->pluck('id', 'reservation_unit_id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        $resolve = static function (int $unitId, TransactionCode $code, ?TransactionCode $follows = null) use (&$resolve, $rules, $unitFolios): ?int {
            foreach ($rules as $rule) {
                $unitMatches = $rule->reservation_unit_id === null || $rule->reservation_unit_id === $unitId;
                $codeMatches = $rule->transaction_code_id === null || $rule->transaction_code_id === $code->id;
                $catMatches = $rule->category === null || $rule->category->value === $code->category->value;

                if ($unitMatches && $codeMatches && $catMatches) {
                    return $rule->target_folio_id;
                }
            }

            if ($follows !== null) {
                return $resolve($unitId, $follows, null);
            }

            return $unitFolios[$unitId] ?? null;
        };

        return $resolve;
    }

    private function specificity(FolioRoutingRule $rule): int
    {
        $level = match (true) {
            $rule->transaction_code_id !== null => 4,
            $rule->category !== null => 2,
            default => 0,
        };

        return $level + ($rule->reservation_unit_id === null ? 0 : 1);
    }
}
