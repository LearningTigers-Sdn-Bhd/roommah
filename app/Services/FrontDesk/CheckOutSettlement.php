<?php

declare(strict_types=1);

namespace App\Services\FrontDesk;

use App\Data\FrontDesk\CheckOutRoomShareData;
use App\Data\FrontDesk\UnitCheckOutPreviewData;
use App\Data\FrontDesk\UnitPendingLineData;
use App\Enums\Catalogues\TransactionKind;
use App\Enums\Folio\FolioStatus;
use App\Enums\Folio\FolioType;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\Payments\Payment;
use App\Models\Reservations\ReservationUnit;
use App\Services\Folio\FolioBalance;
use App\Services\Payments\OnlineRefundLedger;
use App\Services\Reservations\LineSourceUnits;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * Shared live settlement calculator for check-out previews, unit check-out, and group check-out.
 */
final class CheckOutSettlement
{
    public function __construct(
        private FolioBalance $folioBalance,
        private LineSourceUnits $lineSourceUnits,
        private IncomingScheduledCharges $incomingScheduledCharges,
        private CheckOutRefundPool $refundPool,
        private OnlineRefundLedger $onlineRefundLedger,
    ) {}

    /**
     * @param  list<UnitPendingLineData>  $pendingLines
     */
    public function for(
        ReservationUnit $unit,
        bool $canRefund,
        bool $canCollect = false,
        bool $canMoveCharges = false,
        array $pendingLines = [],
    ): UnitCheckOutPreviewData {
        $folios = $this->folios($unit);
        $pending = array_reduce(
            $pendingLines,
            static fn (BigDecimal $sum, UnitPendingLineData $line): BigDecimal => $sum->plus($line->amount),
            BigDecimal::zero(),
        );
        $balance = $this->balance($folios)->plus($pending);
        $deposits = $this->refundPool->heldDeposits($folios);
        $held = $deposits->reduce(
            fn (BigDecimal $sum, Payment $payment): BigDecimal => $sum->plus($this->refundPool->refundable($payment)),
            BigDecimal::zero(),
        );
        $refunds = $this->refundPool->refunds($folios, $balance);
        $charges = $this->charges($folios)->plus($pending);
        $incoming = $this->incomingScheduled($unit, $folios);
        $messages = array_filter([
            $incoming === [] ? null : IncomingScheduledCharges::message($incoming),
            $refunds['unrefundable'] ? (string) __('Part of this credit cannot be refunded here. Open the folio.') : null,
        ]);
        $split = $this->roomShares($unit, $folios);
        $others = array_diff_key($split['shares'], [$unit->id => true]);
        $names = $others === [] ? [] : $this->incomingScheduledCharges->unitNames($unit->property_id, array_keys($split['shares']));

        $masterBalance = $this->reservationFolioTypeBalance($unit, FolioType::Master);
        $thirdPartyBalance = $this->reservationFolioTypeBalance($unit, FolioType::ThirdParty);

        return new UnitCheckOutPreviewData(
            balance: (string) $balance->toScale(2),
            owing: (string) ($balance->isPositive() ? $balance : BigDecimal::zero())->toScale(2),
            depositHeld: (string) $held->toScale(2),
            refundDefault: (string) $refunds['default']->toScale(2),
            depositMethod: $deposits->first()?->paymentMethod->name,
            canRefund: $canRefund,
            folioKey: $folios->first() === null ? null : (string) $folios->first()->id,
            error: $messages === [] ? null : implode(' ', $messages),
            canCollect: $canCollect,
            rooms: $others === [] ? [] : array_map(
                static fn (int $unitId): CheckOutRoomShareData => new CheckOutRoomShareData(
                    $names[$unitId] ?? '—',
                    (string) $split['shares'][$unitId]->toScale(2),
                    $unitId === $unit->id,
                ),
                array_keys($split['shares']),
            ),
            otherLineIds: $split['otherLineIds'],
            receivesScheduled: $incoming !== [],
            canMoveCharges: $canMoveCharges,
            refundable: (string) $refunds['refundable']->toScale(2),
            refundParts: $refunds['parts'],
            charges: (string) $charges->toScale(2),
            paid: (string) $balance->minus($charges)->plus($held)->toScale(2),
            pendingLines: $pendingLines,
            pendingTotal: (string) $pending->toScale(2),
            masterBalance: (string) $masterBalance->toScale(2),
            thirdPartyBalance: (string) $thirdPartyBalance->toScale(2),
            fingerprint: $this->fingerprint($unit, $folios, $pendingLines),
        );
    }

    /**
     * @param  Collection<int, Folio>  $folios
     * @param  list<UnitPendingLineData>  $pendingLines
     */
    public function fingerprint(ReservationUnit $unit, Collection $folios, array $pendingLines = []): string
    {
        $folioIds = $folios->pluck('id')->all();
        $lastLineId = $folioIds === [] ? 0 : (int) FolioLine::query()->where('property_id', $unit->property_id)->whereIn('folio_id', $folioIds)->max('id');
        $lastPaymentId = $folioIds === [] ? 0 : (int) Payment::query()->where('property_id', $unit->property_id)->whereIn('folio_id', $folioIds)->max('id');
        $pendingTotal = array_reduce(
            $pendingLines,
            static fn (BigDecimal $sum, UnitPendingLineData $line): BigDecimal => $sum->plus($line->amount),
            BigDecimal::zero(),
        );

        return hash('sha256', json_encode([
            'unit' => $unit->id,
            'status' => $unit->status->value,
            'departure' => $unit->departure_date->toDateString(),
            'balance' => (string) $this->balance($folios)->toScale(2),
            'pending' => (string) $pendingTotal->toScale(2),
            'lastLineId' => $lastLineId,
            'lastPaymentId' => $lastPaymentId,
        ], JSON_THROW_ON_ERROR));
    }

    /**
     * @param  Collection<int, Folio>  $folios
     */
    public function charges(Collection $folios): BigDecimal
    {
        $ids = $folios->pluck('id')->all();

        if ($ids === []) {
            return BigDecimal::zero();
        }

        $total = FolioLine::query()
            ->where('property_id', $folios->firstOrFail()->property_id)->whereIn('folio_id', $ids)
            ->where('kind', '!=', TransactionKind::Payment->value)
            ->sum('amount');

        return BigDecimal::of((string) ($total ?: '0'));
    }

    /**
     * @param  Collection<int, Folio>  $folios
     */
    public function balance(Collection $folios): BigDecimal
    {
        return $folios->reduce(
            fn (BigDecimal $sum, Folio $folio): BigDecimal => $sum->plus($this->settledBalance($folio)),
            BigDecimal::zero(),
        );
    }

    public function settledBalance(Folio $folio): BigDecimal
    {
        return BigDecimal::of($this->folioBalance->forFolio($folio))->plus($this->onlineRefundLedger->pendingOnFolio($folio));
    }

    /**
     * @param  Collection<int, Folio>  $folios
     * @return list<string>
     */
    public function incomingScheduled(ReservationUnit $unit, Collection $folios): array
    {
        return array_values($folios
            ->where('status', FolioStatus::Open)
            ->flatMap(fn (Folio $folio): array => $this->incomingScheduledCharges->for($folio, $unit->id))
            ->unique()
            ->values()
            ->all());
    }

    /**
     * @param  Collection<int, Folio>  $folios
     * @return list<string>
     */
    public function heldForOtherRooms(ReservationUnit $unit, Collection $folios): array
    {
        $others = array_filter(
            array_diff_key($this->roomShares($unit, $folios)['shares'], [$unit->id => true]),
            static fn (BigDecimal $amount): bool => $amount->isPositive(),
        );

        if ($others === []) {
            return [];
        }

        $currency = (string) ($unit->property()->with('settings')->first()?->settings->currency ?? 'MYR');
        $names = $this->incomingScheduledCharges->unitNames($unit->property_id, array_keys($others));

        return array_map(
            static fn (int $unitId): string => (string) __(':amount for :room', [
                'amount' => trim($currency.' '.(string) $others[$unitId]->toScale(2)),
                'room' => $names[$unitId] ?? '—',
            ]),
            array_keys($others),
        );
    }

    /**
     * @param  Collection<int, Folio>  $folios
     * @return array{shares: array<int, BigDecimal>, otherLineIds: list<int>}
     */
    public function roomShares(ReservationUnit $unit, Collection $folios): array
    {
        $ids = $folios->pluck('id')->all();

        if ($ids === []) {
            return ['shares' => [$unit->id => BigDecimal::zero()], 'otherLineIds' => []];
        }

        $lines = FolioLine::query()->where('property_id', $unit->property_id)->whereIn('folio_id', $ids)->orderBy('id')->get();
        $sources = $this->lineSourceUnits->for($lines);
        $byId = $lines->keyBy('id');
        $reversed = $lines->pluck('reversal_of_id')->filter()->flip();
        $open = $folios->where('status', FolioStatus::Open)->pluck('id')->flip();
        $shares = [$unit->id => BigDecimal::zero()];
        $otherLineIds = [];

        foreach ($lines as $line) {
            $top = $line->parent_line_id === null ? $line : ($byId->get($line->parent_line_id) ?? $line);
            $unitId = $sources[$top->source_type.':'.$top->source_id] ?? $unit->id;
            $shares[$unitId] = ($shares[$unitId] ?? BigDecimal::zero())->plus((string) $line->amount);

            if ($unitId !== $unit->id && $line->parent_line_id === null && $line->reversal_of_id === null && ! $reversed->has($line->id) && $open->has($line->folio_id)) {
                $otherLineIds[] = $line->id;
            }
        }

        return [
            'shares' => array_filter($shares, static fn (BigDecimal $amount, int $unitId): bool => $unitId === $unit->id || ! $amount->isZero(), ARRAY_FILTER_USE_BOTH),
            'otherLineIds' => $otherLineIds,
        ];
    }

    /**
     * @param  Collection<int, Folio>  $folios
     * @return Collection<int, FolioLine>
     */
    public function movableLines(Collection $folios): Collection
    {
        $openIds = $folios->where('status', FolioStatus::Open)->pluck('id')->all();

        if ($openIds === []) {
            return collect();
        }

        $lines = FolioLine::query()->where('property_id', $folios->firstOrFail()->property_id)->whereIn('folio_id', $openIds)->orderBy('id')->get();
        $reversed = $lines->pluck('reversal_of_id')->filter()->flip();
        $paymentLines = Payment::query()->where('property_id', $folios->firstOrFail()->property_id)->whereIn('folio_id', $openIds)->pluck('folio_line_id')->flip();

        return $lines
            ->filter(static fn (FolioLine $line): bool => $line->parent_line_id === null
                && $line->reversal_of_id === null
                && ! $reversed->has($line->id)
                && ! $paymentLines->has($line->id)
                && $line->kind !== TransactionKind::Payment)
            ->values();
    }

    /**
     * @return EloquentCollection<int, Folio>
     */
    public function folios(ReservationUnit $unit, bool $lockOpen = false): EloquentCollection
    {
        return Folio::query()
            ->where('property_id', $unit->property_id)
            ->where('reservation_unit_id', $unit->id)
            ->where('type', FolioType::Unit->value)
            ->when($lockOpen,
                static fn ($query) => $query->where('status', FolioStatus::Open->value)->lockForUpdate(),
                static fn ($query) => $query->where('status', '!=', FolioStatus::Voided->value),
            )
            ->orderBy('id')
            ->get();
    }

    private function reservationFolioTypeBalance(ReservationUnit $unit, FolioType $type): BigDecimal
    {
        $folios = Folio::query()
            ->where('property_id', $unit->property_id)
            ->where('reservation_id', $unit->reservation_id)
            ->where('type', $type->value)
            ->where('status', '!=', FolioStatus::Voided->value)
            ->get();

        return $this->balance($folios);
    }
}
