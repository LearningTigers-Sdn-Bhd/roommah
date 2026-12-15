<?php

declare(strict_types=1);

namespace App\Services\Reservations;

use App\Enums\Folio\FolioStatus;
use App\Enums\Folio\FolioType;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\Payments\Payment;
use App\Models\Property\Property;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\UnitGuest;
use App\Services\Payments\OnlineRefundLedger;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * Batch-reads folios, balances, posted lines, payments, and source units for the folio statement.
 */
final class FolioStatementLines
{
    public function __construct(
        private LineSourceUnits $lineSourceUnits,
        private CollectedTaxRows $collectedTaxRows,
    ) {}

    /**
     * Master first, then Unit folios in unit order, then ThirdParty folios. Excludes Voided folios.
     *
     * @param  list<int>  $unitOrder
     * @return EloquentCollection<int, Folio>
     */
    public function folios(Property $property, Reservation $reservation, array $unitOrder): EloquentCollection
    {
        /** @var EloquentCollection<int, Folio> $folios */
        $folios = Folio::query()
            ->where('property_id', $property->id)
            ->where('reservation_id', $reservation->id)
            ->where('status', '!=', FolioStatus::Voided->value)
            ->with(['payerGuest:id,full_name', 'payerCompany:id,name'])
            ->get();

        $folios->each(static fn (Folio $folio) => $folio->setRelation('property', $property));

        return $folios->sortBy(static fn (Folio $folio): array => [
            match ($folio->type) {
                FolioType::Event => 3,
                FolioType::Master => 0,
                FolioType::Unit => 1,
                FolioType::ThirdParty => 2,
            },
            $folio->type === FolioType::Unit ? (int) array_search($folio->reservation_unit_id, $unitOrder, true) : 0,
            $folio->id,
        ])->values();
    }

    /**
     * @param  EloquentCollection<int, Folio>  $folios
     * @return array<int, string>
     */
    public function balances(int $propertyId, EloquentCollection $folios): array
    {
        if ($folios->isEmpty()) {
            return [];
        }

        return FolioLine::query()
            ->where('property_id', $propertyId)
            ->whereIn('folio_id', $folios->modelKeys())
            ->groupBy('folio_id')
            ->selectRaw('folio_id, SUM(amount)::numeric(14, 2) AS balance')
            ->pluck('balance', 'folio_id')
            ->map(static fn (mixed $balance): string => (string) $balance)
            ->all();
    }

    /**
     * @return array{
     *     lines: EloquentCollection<int, FolioLine>,
     *     payments: Collection<int, Payment>,
     *     sourceUnits: array<string, int>,
     *     parentsElsewhere: Collection<int, FolioLine>,
     *     parentUnits: array<string, int>,
     * }
     */
    public function forFolio(Folio $folio): array
    {
        /** @var EloquentCollection<int, FolioLine> $lines */
        $lines = $folio->lines()
            ->where('property_id', $folio->property_id)
            ->orderBy('service_date')
            ->orderBy('id')
            ->get();

        $payments = Payment::query()
            ->where('property_id', $folio->property_id)
            ->where('folio_id', $folio->id)
            ->withSum('refunds', 'amount')
            ->withSum([OnlineRefundLedger::PENDING_SUM_RELATION => OnlineRefundLedger::pendingParts(...)], 'amount')
            ->with('paymentMethod:id,name,type')
            ->get()
            ->keyBy('folio_line_id');

        $sourceUnits = $this->lineSourceUnits->for($lines);
        $parentsElsewhere = $this->collectedTaxRows->parentsElsewhere($folio->property_id, $lines);
        $parentUnits = $parentsElsewhere->isEmpty() ? [] : $this->lineSourceUnits->for($parentsElsewhere);

        return [
            'lines' => $lines,
            'payments' => $payments,
            'sourceUnits' => $sourceUnits,
            'parentsElsewhere' => $parentsElsewhere,
            'parentUnits' => $parentUnits,
        ];
    }

    /**
     * @param  list<int>  $guestIds
     * @param  list<int>  $unitIds
     * @return array<int, int>
     */
    public function singlePayerUnits(array $guestIds, array $unitIds): array
    {
        if ($guestIds === [] || $unitIds === []) {
            return [];
        }

        return UnitGuest::query()
            ->whereIn('guest_id', $guestIds)
            ->whereIn('reservation_unit_id', $unitIds)
            ->get(['guest_id', 'reservation_unit_id'])
            ->groupBy('guest_id')
            ->filter(static fn (Collection $rows): bool => $rows->count() === 1)
            ->map(static fn (Collection $rows): int => (int) $rows->first()->reservation_unit_id)
            ->all();
    }
}
