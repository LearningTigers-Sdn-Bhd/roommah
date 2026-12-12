<?php

declare(strict_types=1);

namespace App\Services\Reservations;

use App\Enums\Catalogues\SystemTransactionCode;
use App\Enums\Catalogues\TransactionKind;
use App\Enums\Folio\FolioStatus;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\Reservations\Reservation;
use Brick\Math\BigDecimal;
use Illuminate\Support\Collection;

/**
 * Finds movable live charge trees across Open folios of a reservation with their exact tree totals.
 */
final class MoveChargesCandidates
{
    /**
     * @return array{folios: Collection<int, Folio>, lines: list<array{id: int, folio_id: int, description: string, service_date: string, total: string, child_folio_totals: array<int, string>}>}
     */
    public function for(Reservation $reservation, Folio $target): array
    {
        $folios = Folio::query()
            ->where('property_id', $reservation->property_id)
            ->where('reservation_id', $reservation->id)
            ->where('status', FolioStatus::Open->value)
            ->orderBy('id')
            ->get()
            ->keyBy('id');

        $folioIds = $folios->keys()->all();

        if ($folioIds === []) {
            return ['folios' => $folios, 'lines' => []];
        }

        $allLines = FolioLine::query()
            ->where('property_id', $reservation->property_id)
            ->whereIn('folio_id', $folioIds)
            ->with('transactionCode:id,system_key')
            ->orderBy('service_date')
            ->orderBy('id')
            ->get();

        $reversed = $allLines->pluck('reversal_of_id')->filter()->flip();
        /** @var array<int, list<FolioLine>> $childrenByParent */
        $childrenByParent = [];

        foreach ($allLines as $line) {
            if ($line->parent_line_id !== null) {
                $childrenByParent[$line->parent_line_id][] = $line;
            }
        }
        $candidates = [];

        foreach ($allLines as $line) {
            if ($line->folio_id === $target->id
                || $line->parent_line_id !== null
                || $line->reversal_of_id !== null
                || $reversed->has($line->id)
                || $line->kind !== TransactionKind::Charge
                || $line->transactionCode->system_key === SystemTransactionCode::FolioTransfer->value) {
                continue;
            }

            $totalsByFolio = $this->treeTotalsByFolio($line, $childrenByParent, $reversed);
            $sourceTotal = (string) ($totalsByFolio[$line->folio_id] ?? BigDecimal::zero())->toScale(2);
            $otherTotals = [];

            foreach ($totalsByFolio as $fId => $amt) {
                if ($fId !== $line->folio_id) {
                    $otherTotals[$fId] = (string) $amt->toScale(2);
                }
            }

            $candidates[] = [
                'id' => $line->id,
                'folio_id' => $line->folio_id,
                'description' => $line->description,
                'service_date' => $line->service_date->toDateString(),
                'total' => $sourceTotal,
                'child_folio_totals' => $otherTotals,
            ];
        }

        return ['folios' => $folios, 'lines' => $candidates];
    }

    /**
     * @param  array<int, list<FolioLine>>  $childrenByParent
     * @param  Collection<int|string, int|string>  $reversed
     * @return array<int, BigDecimal>
     */
    private function treeTotalsByFolio(FolioLine $line, array $childrenByParent, Collection $reversed): array
    {
        $totals = [$line->folio_id => BigDecimal::of((string) $line->amount)];

        foreach ($childrenByParent[$line->id] ?? [] as $child) {
            /** @var FolioLine $child */
            if ($reversed->has($child->id)) {
                continue;
            }

            foreach ($this->treeTotalsByFolio($child, $childrenByParent, $reversed) as $fId => $amt) {
                $totals[$fId] = ($totals[$fId] ?? BigDecimal::zero())->plus($amt);
            }
        }

        return $totals;
    }
}
