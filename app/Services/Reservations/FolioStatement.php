<?php

declare(strict_types=1);

namespace App\Services\Reservations;

use App\Data\Folio\FolioData;
use App\Data\Folio\FolioOptionData;
use App\Data\Folio\FolioRailItemData;
use App\Data\Folio\PostFolioOptionData;
use App\Data\Reservations\ReservationUnitDetailData;
use App\Enums\Folio\FolioStatus;
use App\Enums\Folio\FolioType;
use App\Enums\Reservations\UnitStatus;
use App\Models\Folio\Folio;
use App\Models\Property\Property;
use App\Models\Reservations\Reservation;
use App\Services\BusinessDates\CurrentBusinessDate;
use App\Services\Folio\Contracts\CityLedgerSettlement;
use Illuminate\Support\Collection;

/**
 * Orchestrates read-only folio statement generation (rail + selected folio + scheduled rows + totals).
 * Never creates a folio.
 */
final class FolioStatement
{
    public function __construct(
        private ScheduledFolioRows $scheduledRows,
        private FolioStatementLines $lines,
        private FolioStatementRows $rows,
        private FolioStatementTotals $totals,
        private CollectedTaxRows $collectedTaxRows,
        private CurrentBusinessDate $currentBusinessDate,
        private FolioOnlineRefunds $onlineRefunds,
        private CityLedgerSettlement $settlement,
    ) {}

    /**
     * @param  list<ReservationUnitDetailData>  $units
     * @param  array{postCharge?: bool, reverse?: bool, transfer?: bool, discount?: bool, close?: bool, reopen?: bool, recordPayment?: bool, refund?: bool, printVoucher?: bool, changePrice?: bool, manual?: bool, viewGuests?: bool, invoice?: bool, company?: bool}  $can
     * @return array{folios: list<FolioRailItemData>, folio: FolioData|null, projection: ScheduledProjection}
     */
    public function build(
        Property $property,
        Reservation $reservation,
        array $units,
        string $selected = '',
        array $can = [],
        ?ScheduledProjection $projection = null,
    ): array {
        $unitLabels = [];
        $unitOrder = [];

        foreach ($units as $unit) {
            $unitOrder[] = $unit->id;
            $unitLabels[$unit->id] = $unit->assignedLabel ?? $unit->roomTypeName;
        }

        $folios = $this->lines->folios($property, $reservation, $unitOrder);
        $balances = $this->lines->balances($property->id, $folios);
        $projection ??= $this->scheduledRows->forReservation($property, $reservation, $unitLabels);

        /** @var Collection<int, array{key: string, folio: Folio|null, unit: int|null, item: FolioRailItemData}> $entries */
        $entries = collect();

        foreach ($folios as $folio) {
            $entries->push([
                'key' => (string) $folio->id,
                'folio' => $folio,
                'unit' => null,
                'item' => new FolioRailItemData(
                    key: (string) $folio->id,
                    kind: $folio->type->value,
                    name: $this->name($folio, $unitLabels),
                    subtitle: (($can['viewGuests'] ?? false) ? $folio->payerGuest?->full_name : null) ?? $folio->payerCompany?->name,
                    status: $folio->status->value,
                    statusLabel: $folio->status->label(),
                    balance: $balances[$folio->id] ?? '0.00',
                ),
            ]);
        }

        $notStartedUnits = collect($projection->blocks)
            ->where('target', null)
            ->pluck('unit')
            ->unique()
            ->values();

        foreach ($notStartedUnits as $unitId) {
            $entries->push([
                'key' => 'u'.$unitId,
                'folio' => null,
                'unit' => (int) $unitId,
                'item' => new FolioRailItemData(
                    key: 'u'.$unitId,
                    kind: 'not_started',
                    name: __('Unit :unit', ['unit' => $unitLabels[$unitId] ?? '—']),
                    subtitle: __('Not started'),
                    status: null,
                    statusLabel: null,
                    balance: null,
                ),
            ]);
        }

        $open = $entries->firstWhere('key', $selected)
            ?? $entries->first(static fn (array $e): bool => $e['folio'] instanceof Folio && $e['folio']->type === FolioType::Master)
            ?? $entries->first();

        return [
            'folios' => array_values($entries->map(static fn (array $e): FolioRailItemData => $e['item'])->all()),
            'folio' => $open === null ? null : $this->buildOpen($property, $open, $entries, $folios->keyBy('id'), $units, $projection, $balances, $can, $unitLabels),
            'projection' => $projection,
        ];
    }

    /**
     * @param  array<int, string>  $unitLabels
     */
    public function name(Folio $folio, array $unitLabels): string
    {
        return match ($folio->type) {
            FolioType::Event => __('Event'),
            FolioType::Master => __('Master'),
            FolioType::Unit => __('Unit :unit', ['unit' => $unitLabels[$folio->reservation_unit_id] ?? '—']),
            FolioType::ThirdParty => __('Third party'),
        };
    }

    /**
     * @param  array{key: string, folio: Folio|null, unit: int|null, item: FolioRailItemData}  $entry
     * @param  Collection<int, array{key: string, folio: Folio|null, unit: int|null, item: FolioRailItemData}>  $entries
     * @param  Collection<int, Folio>  $foliosById
     * @param  list<ReservationUnitDetailData>  $units
     * @param  array<int, string>  $balances
     * @param  array{postCharge?: bool, reverse?: bool, transfer?: bool, discount?: bool, close?: bool, reopen?: bool, recordPayment?: bool, refund?: bool, printVoucher?: bool, changePrice?: bool, manual?: bool, viewGuests?: bool, invoice?: bool, company?: bool}  $can
     * @param  array<int, string>  $unitLabels
     */
    private function buildOpen(
        Property $property,
        array $entry,
        Collection $entries,
        Collection $foliosById,
        array $units,
        ScheduledProjection $projection,
        array $balances,
        array $can,
        array $unitLabels,
    ): FolioData {
        $folio = $entry['folio'];
        $isOpen = $folio instanceof Folio && $folio->status === FolioStatus::Open;
        $canMoveCharges = $isOpen
            && ($can['transfer'] ?? false)
            && $entries->contains(static fn (array $o): bool => $o['folio'] instanceof Folio && $o['folio']->id !== $folio->id && $o['folio']->status === FolioStatus::Open);

        $postUnits = $isOpen && ($can['postCharge'] ?? false)
            ? array_values(array_map(
                static fn (ReservationUnitDetailData $u): FolioOptionData => new FolioOptionData($u->id, $u->assignedLabel ?? $u->roomTypeName),
                array_filter($units, static fn (ReservationUnitDetailData $u): bool => in_array($u->status, [UnitStatus::CheckedIn->value, UnitStatus::CheckedOut->value], true)
                    && ($folio->reservation_unit_id === null || $u->id === $folio->reservation_unit_id)),
            ))
            : [];

        $postRooms = $postUnits === [] ? [] : array_values(array_map(
            static fn (ReservationUnitDetailData $u): FolioOptionData => new FolioOptionData($u->id, $u->assignedLabel ?? $u->roomTypeName),
            array_filter($units, static fn (ReservationUnitDetailData $u): bool => in_array($u->status, [UnitStatus::CheckedIn->value, UnitStatus::CheckedOut->value], true)),
        ));

        $postFolios = $this->postFolioOptions($entries, $postRooms);
        $allowedChargeActions = $isOpen ? array_values(array_filter([
            ($can['reverse'] ?? false) ? 'reverse' : null,
            $canMoveCharges ? 'move' : null,
        ])) : [];

        $priceUnitIds = $isOpen && ($can['changePrice'] ?? false)
            ? array_values(array_map(
                static fn (ReservationUnitDetailData $u): int => $u->id,
                array_filter($units, static fn (ReservationUnitDetailData $u): bool => in_array($u->status, [UnitStatus::Confirmed->value, UnitStatus::CheckedIn->value], true)),
            ))
            : [];

        $postedRows = [];
        $discountable = false;

        if ($folio instanceof Folio) {
            $loaded = $this->lines->forFolio($folio);
            $discountable = $this->totals->hasDiscountableCharge($loaded['lines']);
            $postedRows = $this->rows->posted(
                $loaded['lines'],
                $loaded['payments'],
                $loaded['sourceUnits'],
                $loaded['parentsElsewhere'],
                $loaded['parentUnits'],
                $allowedChargeActions,
                $unitLabels,
                $priceUnitIds,
                [
                    'canEdit' => $isOpen && ($can['manual'] ?? false),
                    'canRemoveDiscount' => $isOpen && ($can['discount'] ?? false),
                    'canRefund' => $isOpen && ($can['refund'] ?? false),
                    'canDownloadReceipt' => $can['recordPayment'] ?? false,
                    'canPrintVoucher' => $can['printVoucher'] ?? false,
                    'businessDate' => $this->currentBusinessDate->date($property)?->toDateString(),
                ],
            );
        }

        $scheduledRows = $this->rows->scheduled($projection->blocks, $folio, $entry['unit'], $foliosById, $can['printVoucher'] ?? false);
        $summary = $this->totals->summarize($folio instanceof Folio ? ($balances[$folio->id] ?? '0.00') : null, $postedRows, $scheduledRows);
        $allRows = [...$postedRows, ...$scheduledRows];
        $settle = $folio !== null && ($can['invoice'] ?? false) && $this->settlement->canSettle($folio);

        return new FolioData(
            key: $entry['key'],
            kind: $entry['item']->kind,
            name: $entry['item']->name,
            status: $entry['item']->status,
            statusLabel: $entry['item']->statusLabel,
            number: $folio?->number,
            invoiceNumber: $folio?->invoice_number,
            balance: $summary['balance'],
            scheduledTotal: $summary['scheduledTotal'],
            projectedTotal: $summary['projectedTotal'],
            projectionIncomplete: $projection->incomplete,
            projectionProblems: $projection->problems,
            lineCount: $summary['lineCount'],
            rows: $allRows,
            canPostCharge: $postUnits !== [],
            postUnits: $postUnits,
            postFolios: $postFolios,
            postRooms: $postRooms,
            canApplyDiscount: $isOpen && ($can['discount'] ?? false) && $discountable,
            canMoveCharges: $canMoveCharges,
            canClose: $isOpen && ($can['close'] ?? false),
            canReopen: $folio instanceof Folio && $folio->status === FolioStatus::Closed && ($can['reopen'] ?? false),
            canPrintVoucher: ($can['printVoucher'] ?? false) && array_any($allRows, static fn ($r): bool => $r->printable),
            canPrintInvoice: $folio instanceof Folio && $folio->status === FolioStatus::Closed && $folio->invoice_number !== null && ($can['printVoucher'] ?? false),
            canManageManually: $isOpen && ($can['manual'] ?? false),
            paymentUnitId: $folio === null ? $entry['unit'] : null,
            payerCompanyName: $folio?->payerCompany?->name,
            canSettle: $settle,
            creditWarning: $settle ? $this->settlement->creditWarning($folio) : null,
            arInvoiceId: ($can['company'] ?? false) && $folio?->status === FolioStatus::Closed && $folio->payer_company_id !== null
                ? $this->settlement->invoiceId($folio) : null,
            collectedTaxNote: $this->collectedTaxRows->note($allRows, $foliosById),
            onlineRefunds: $this->onlineRefunds->for($folio, $isOpen && ($can['refund'] ?? false), $postedRows),
        );
    }

    /**
     * @param  Collection<int, array{key: string, folio: Folio|null, unit: int|null, item: FolioRailItemData}>  $entries
     * @param  list<FolioOptionData>  $postRooms
     * @return list<PostFolioOptionData>
     */
    private function postFolioOptions(Collection $entries, array $postRooms): array
    {
        if ($postRooms === []) {
            return [];
        }

        $guestIds = array_values($entries
            ->map(static fn (array $e): ?int => $e['folio'] instanceof Folio && $e['folio']->type === FolioType::ThirdParty ? $e['folio']->payer_guest_id : null)
            ->filter()
            ->unique()
            ->all());
        $payerUnits = $this->lines->singlePayerUnits($guestIds, array_map(static fn (FolioOptionData $r): int => $r->id, $postRooms));

        $existing = $entries
            ->filter(static fn (array $e): bool => $e['folio'] instanceof Folio && $e['folio']->status === FolioStatus::Open)
            ->map(static fn (array $e): PostFolioOptionData => new PostFolioOptionData(
                id: $e['folio']->id,
                label: trim($e['item']->name.' · '.($e['item']->subtitle ?? ''), ' ·'),
                unitId: $e['folio']->type === FolioType::Unit ? $e['folio']->reservation_unit_id : null,
                defaultUnitId: $e['folio']->type === FolioType::ThirdParty ? ($payerUnits[$e['folio']->payer_guest_id] ?? null) : null,
            ))
            ->values()
            ->all();

        $withFolio = $entries->map(static fn (array $e): ?int => $e['folio']?->reservation_unit_id)->filter()->all();
        $newFolios = array_values(array_map(
            static fn (FolioOptionData $r): PostFolioOptionData => new PostFolioOptionData(null, __('Unit :unit · new folio', ['unit' => $r->label]), $r->id),
            array_filter($postRooms, static fn (FolioOptionData $r): bool => ! in_array($r->id, $withFolio, true)),
        ));

        return [...$existing, ...$newFolios];
    }
}
