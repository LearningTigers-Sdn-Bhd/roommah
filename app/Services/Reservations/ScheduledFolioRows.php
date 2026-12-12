<?php

declare(strict_types=1);

namespace App\Services\Reservations;

use App\Data\Folio\FolioRowData;
use App\Enums\Catalogues\SystemTransactionCode;
use App\Enums\Catalogues\TransactionKind;
use App\Enums\Folio\FolioStatus;
use App\Enums\Folio\FolioType;
use App\Enums\Reservations\StayType;
use App\Enums\Reservations\UnitStatus;
use App\Models\Catalogues\TransactionCode;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\Property\Property;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\UnitAddOn;
use App\Models\Reservations\UnitNight;
use App\Services\BusinessDates\FirstBusinessDate;
use App\Services\Folio\CollectedTaxPayer;
use App\Services\Folio\DayUseChargeQuote;
use App\Services\Folio\FolioRouter;
use App\Services\Folio\NightChargeQuote;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;

/**
 * Single read-only scheduled-charge calculator shared by FolioStatement, BookingSummaryBuilder,
 * and ReservationOverview. Batch-loads all stay, waiver, tax, and routing data and surfaces
 * incomplete projections when required pricing or tax data is missing or refused.
 */
final class ScheduledFolioRows
{
    public function __construct(
        private FolioRouter $folioRouter,
        private NightChargeQuote $nightChargeQuote,
        private DayUseChargeQuote $dayUseChargeQuote,
        private FirstBusinessDate $firstBusinessDate,
        private CollectedTaxPayer $collectedTaxPayer,
        private ScheduledRowBuilder $rowBuilder,
    ) {}

    /**
     * @param  array<int, string>  $unitLabels
     */
    public function forReservation(Property $property, Reservation $reservation, array $unitLabels = []): ScheduledProjection
    {
        $property->loadMissing('settings');
        $reservation->loadMissing('booker');
        $currency = $property->settings?->currency;

        if ($currency === null) {
            return new ScheduledProjection([], true, [[
                'code' => 'missing_pricing_config',
                'message' => __('Configure property currency settings to calculate projected charges.'),
                'unit_id' => null,
                'source_key' => null,
            ]]);
        }

        $units = $reservation->units()
            ->whereIn('status', array_map(static fn (UnitStatus $s): string => $s->value, UnitStatus::holdingInventory()))
            ->with([
                'roomType:id,name,sell_unit',
                'discount',
                'taxWaivers:id,reservation_unit_id,tax_id',
                'nights' => static fn ($q) => $q->orderBy('date')->with('ratePlan:id,name'),
                'addOns' => static fn ($q) => $q->whereNull('folio_line_id')->orderBy('id')->with('chargeItem.transactionCode'),
                'dayUse',
                'guests' => static fn ($q) => $q->where('is_primary', true)->with('guest:id,nationality_code'),
            ])
            ->orderBy('id')
            ->get();

        if ($units->isEmpty()) {
            return new ScheduledProjection([], false, []);
        }

        $codes = TransactionCode::query()
            ->where('property_id', $property->id)
            ->where('active', true)
            ->whereIn('system_key', [SystemTransactionCode::RoomRevenue->value, SystemTransactionCode::DayUseRevenue->value])
            ->get()
            ->keyBy('system_key');
        $roomCode = $codes->get(SystemTransactionCode::RoomRevenue->value);
        $dayUseCode = $codes->get(SystemTransactionCode::DayUseRevenue->value);

        $postedKeys = $this->postedKeys($property->id, $units);
        $propertyTaxes = $this->nightChargeQuote->propertyTaxes($property);
        $resolve = $this->folioRouter->resolverFor($property->id, $reservation->id);
        $guestTaxIds = $this->collectedTaxPayer->resolverFor($property->id, $reservation->id, $reservation->collected_taxes_payer?->value);
        $unitFolioIds = Folio::query()
            ->where('property_id', $property->id)
            ->where('reservation_id', $reservation->id)
            ->where('type', FolioType::Unit->value)
            ->where('status', '!=', FolioStatus::Voided->value)
            ->orderBy('id')
            ->pluck('id', 'reservation_unit_id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();
        $goLive = $this->firstBusinessDate->date($property)?->toDateString();

        $blocks = [];
        $problems = [];

        foreach ($units as $unit) {
            /** @var ReservationUnit $unit */
            $label = $unitLabels[$unit->id] ?? null;
            $nationality = $unit->guests->first()?->guest->nationality_code ?? $reservation->booker->nationality_code;
            $waivedIds = array_values(array_map(intval(...), $unit->taxWaivers->pluck('tax_id')->all()));

            if ($unit->stay_type === StayType::DayUse && ! isset($postedKeys['dayuse:'.$unit->id])) {
                if ($unit->dayUse === null) {
                    $problems[] = ['code' => 'missing_pricing_config', 'message' => __('The day-use unit is missing its booked block.'), 'unit_id' => $unit->id, 'source_key' => 'dayuse:'.$unit->id];
                } elseif ($dayUseCode === null) {
                    $problems[] = ['code' => 'missing_transaction_code', 'message' => __('Configure the Day use transaction code to project day-use charges.'), 'unit_id' => $unit->id, 'source_key' => 'dayuse:'.$unit->id];
                } else {
                    $quote = $this->dayUseChargeQuote->quote($property, $propertyTaxes, $unit, (string) $unit->dayUse->amount, $unit->dayUse->starts_at, $unit->dayUse->ends_at, $dayUseCode, $nationality, $waivedIds);

                    if ($quote->isRefused()) {
                        $problems[] = ['code' => (string) $quote->refusal, 'message' => __('Day-use charge could not be quoted.'), 'unit_id' => $unit->id, 'source_key' => 'dayuse:'.$unit->id];
                    } else {
                        foreach ($quote->charges as $charge) {
                            if (! $charge->tax->isCalculated()) {
                                $problems[] = ['code' => (string) ($charge->tax->refusalReason ?? 'tax_unavailable'), 'message' => __('Tax could not be calculated for scheduled day-use charge.'), 'unit_id' => $unit->id, 'source_key' => $charge->key];
                            }

                            $blocks[] = [
                                'target' => $resolve($unit->id, $charge->code, $charge->follows),
                                'unit' => $unit->id,
                                'date' => $unit->dayUse->date->toDateString(),
                                'code' => $charge->code,
                                'follows' => $charge->follows,
                                'rows' => $this->rowBuilder->chargeRows($charge, $unit->dayUse->date->toDateString(), false, $label),
                            ];
                        }
                    }
                }
            }

            $first = true;

            foreach ($unit->nights as $night) {
                /** @var UnitNight $night */
                $isFirst = $first;
                $first = false;
                $nightKey = 'night:'.$night->id;

                if (isset($postedKeys[$nightKey]) || ($goLive !== null && $night->date->toDateString() < $goLive)) {
                    continue;
                }

                if ($roomCode === null) {
                    $problems[] = ['code' => 'missing_transaction_code', 'message' => __('Configure the Room revenue transaction code to project nightly charges.'), 'unit_id' => $unit->id, 'source_key' => $nightKey];

                    continue;
                }

                $quote = $this->nightChargeQuote->quote($property, $propertyTaxes, $unit, $night, $isFirst, $roomCode, $nationality, null, $waivedIds);

                if ($quote->isRefused()) {
                    $problems[] = ['code' => (string) $quote->refusal, 'message' => __('Scheduled room night could not be quoted.'), 'unit_id' => $unit->id, 'source_key' => $nightKey];

                    continue;
                }

                foreach ($quote->charges as $index => $charge) {
                    if (! $charge->tax->isCalculated()) {
                        $problems[] = ['code' => (string) ($charge->tax->refusalReason ?? 'tax_unavailable'), 'message' => __('Tax could not be calculated for scheduled room night.'), 'unit_id' => $unit->id, 'source_key' => $charge->key];
                    }

                    $target = $resolve($unit->id, $charge->code, $charge->follows);
                    $rows = $this->rowBuilder->chargeRows($charge, $night->date->toDateString(), $charge->key === $nightKey && $night->override_amount !== null, $label);
                    $guestKeys = array_map(static fn (int $taxId): string => $charge->key.':tax:'.$taxId, $index === 0 ? $guestTaxIds($unit->id, $target) : []);
                    $blocks[] = [
                        'target' => $target,
                        'unit' => $unit->id,
                        'date' => $night->date->toDateString(),
                        'code' => $charge->code,
                        'follows' => $charge->follows,
                        'rows' => array_values(array_filter($rows, static fn (FolioRowData $r): bool => ! in_array($r->key, $guestKeys, true))),
                    ];
                    $guestRows = array_values(array_filter($rows, static fn (FolioRowData $r): bool => in_array($r->key, $guestKeys, true)));

                    if ($guestRows !== []) {
                        $blocks[] = [
                            'target' => $unitFolioIds[$unit->id] ?? null,
                            'unit' => $unit->id,
                            'date' => $night->date->toDateString(),
                            'code' => $charge->code,
                            'rows' => $guestRows,
                            'guestTax' => true,
                            'parentRow' => $rows[0],
                            'parentTarget' => $target,
                        ];
                    }
                }
            }

            foreach ($unit->addOns as $addOn) {
                /** @var UnitAddOn $addOn */
                $addOnKey = 'addon:'.$addOn->id;

                if (isset($postedKeys[$addOnKey])) {
                    continue;
                }

                $code = $addOn->chargeItem->transactionCode;
                if ($code->kind !== TransactionKind::Charge) {
                    $problems[] = ['code' => 'missing_transaction_code', 'message' => __('Configure a charge transaction code for the scheduled add-on.'), 'unit_id' => $unit->id, 'source_key' => $addOnKey];

                    continue;
                }

                $date = ($addOn->service_date ?? $unit->arrival_date)->toDateString();
                $built = $this->rowBuilder->addOnRows($property, $propertyTaxes, $addOn, $code, $date, $currency, $nationality, $label);

                if (! $built['tax']->isCalculated()) {
                    $problems[] = ['code' => (string) ($built['tax']->refusalReason ?? 'tax_unavailable'), 'message' => __('Tax could not be calculated for scheduled add-on.'), 'unit_id' => $unit->id, 'source_key' => $addOnKey];
                }

                $blocks[] = ['target' => $resolve($unit->id, $code, null), 'unit' => $unit->id, 'date' => $date, 'code' => $code, 'rows' => $built['rows']];
            }
        }

        usort($blocks, static fn (array $a, array $b): int => [$a['date'], $a['unit']] <=> [$b['date'], $b['unit']]);

        return new ScheduledProjection($blocks, $problems !== [], $problems);
    }

    /**
     * @param  EloquentCollection<int, ReservationUnit>  $units
     * @return array<string, true>
     */
    private function postedKeys(int $propertyId, EloquentCollection $units): array
    {
        $keys = [];
        $nightIds = [];
        $addOnIds = [];

        foreach ($units as $unit) {
            if ($unit->stay_type === StayType::DayUse) {
                $keys[] = 'dayuse:'.$unit->id;
            }

            foreach ($unit->nights as $night) {
                $keys[] = 'night:'.$night->id;
                $nightIds[] = $night->id;
            }

            foreach ($unit->addOns as $addOn) {
                $keys[] = 'addon:'.$addOn->id;
                $addOnIds[] = $addOn->id;
            }
        }

        $found = [];

        if ($keys !== []) {
            foreach (FolioLine::query()->where('property_id', $propertyId)->whereIn('idempotency_key', $keys)->pluck('idempotency_key') as $k) {
                $found[(string) $k] = true;
            }
        }

        if ($nightIds !== []) {
            $nightMorph = (new UnitNight)->getMorphClass();

            foreach (FolioLine::query()->where('property_id', $propertyId)->where('source_type', $nightMorph)->whereIn('source_id', $nightIds)->pluck('source_id') as $id) {
                $found['night:'.(int) $id] = true;
            }
        }

        if ($addOnIds !== []) {
            $addOnMorph = (new UnitAddOn)->getMorphClass();

            foreach (FolioLine::query()->where('property_id', $propertyId)->where('source_type', $addOnMorph)->whereIn('source_id', $addOnIds)->pluck('source_id') as $id) {
                $found['addon:'.(int) $id] = true;
            }
        }

        return $found;
    }
}
