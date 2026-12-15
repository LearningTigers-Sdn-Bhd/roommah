<?php

declare(strict_types=1);

namespace App\Services\NightAudit;

use App\Data\NightAudit\ReadinessEntry;
use App\Data\NightAudit\ReadinessGroup;
use App\Enums\Folio\FolioStatus;
use App\Enums\Folio\FolioType;
use App\Enums\NightAudit\AuditCheck;
use App\Enums\Reservations\UnitStatus;
use App\Models\Folio\Folio;
use App\Models\Property\Property;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Builder;

final class ReadinessFolios
{
    /** @return list<ReadinessGroup> */
    public function groups(Property $property, bool $canOpen): array
    {
        // Restrict candidates before summing ledger lines. Property and reservation ownership are enforced by the folio FKs.
        $folios = Folio::query()
            ->select(['folios.id', 'folios.reservation_id', 'folios.reservation_unit_id', 'folios.type', 'folios.number', 'unit.status as unit_status'])
            ->leftJoin('reservation_units as unit', 'unit.id', '=', 'folios.reservation_unit_id')
            ->where('folios.property_id', $property->id)
            ->where('folios.status', FolioStatus::Open->value)
            ->where(static fn (Builder $query) => $query
                ->whereIn('unit.status', [UnitStatus::CheckedOut->value, UnitStatus::Cancelled->value, UnitStatus::NoShow->value])
                ->orWhere(static fn (Builder $booking) => $booking
                    ->whereIn('folios.type', [FolioType::Master->value, FolioType::ThirdParty->value])
                    ->whereHas('reservation.units')
                    ->whereDoesntHave('reservation.units', static fn ($units) => $units
                        ->whereIn('status', [UnitStatus::CheckedIn->value, UnitStatus::Confirmed->value]))))
            ->withExists(['reservation as has_checked_out_unit' => static fn ($booking) => $booking
                ->whereHas('units', static fn ($units) => $units->where('status', UnitStatus::CheckedOut->value))])
            ->withSum('lines as balance', 'amount')
            ->orderBy('folios.id')
            ->get();

        $findings = [];
        foreach ($folios as $folio) {
            $balance = BigDecimal::of((string) ($folio->getAttribute('balance') ?? '0'))->toScale(2);
            $check = match (true) {
                $folio->getAttribute('unit_status') === UnitStatus::CheckedOut->value => AuditCheck::FolioOpenAfterCheckOut,
                $balance->isNegative() => AuditCheck::MoneyHeldOnClosedBooking,
                $folio->type !== FolioType::Unit && $balance->isPositive() && $folio->getAttribute('has_checked_out_unit') => AuditCheck::MasterNotBilled,
                default => null,
            };

            if ($check !== null && $folio->reservation_id !== null) {
                $findings[$check->value][$folio->reservation_id][] = [$folio, $balance];
            }
        }

        if ($findings === []) {
            return [];
        }

        $currency = $property->loadMissing('settings')->settings?->currency;
        $actions = $canOpen ? ['open_folio'] : [];
        $groups = [];
        foreach ([AuditCheck::FolioOpenAfterCheckOut, AuditCheck::MasterNotBilled, AuditCheck::MoneyHeldOnClosedBooking] as $check) {
            foreach ($findings[$check->value] ?? [] as $reservationId => $items) {
                $total = BigDecimal::zero()->toScale(2);
                $entries = [];
                foreach ($items as [$folio, $balance]) {
                    $amount = $check === AuditCheck::MoneyHeldOnClosedBooking ? $balance->abs() : $balance;
                    $total = $total->plus($amount);
                    $entries[] = new ReadinessEntry(
                        label: $folio->type->label().' '.$folio->number,
                        detail: $this->money($currency, $amount),
                        allowed_actions: $actions,
                        reservation_unit_id: $folio->reservation_unit_id,
                        folio_id: $folio->id,
                        amount: (string) $amount,
                    );
                }

                $names = implode(', ', array_column($entries, 'label'));
                $formatted = $this->money($currency, $total);
                $detail = match ($check) {
                    AuditCheck::MasterNotBilled => __(':folios · :amount owed', ['folios' => $names, 'amount' => $formatted]),
                    AuditCheck::MoneyHeldOnClosedBooking => __(':amount to refund · :folios', ['folios' => $names, 'amount' => $formatted]),
                    default => $names.' · '.$formatted,
                };
                $groups[] = new ReadinessGroup($check, $reservationId, $detail, $entries, $actions, (string) $total, $currency, advice: match ($check) {
                    AuditCheck::MasterNotBilled => __('The audit does not touch this folio. Settle it to the city ledger or collect the balance and close it.'),
                    AuditCheck::MoneyHeldOnClosedBooking => __('The audit does not touch this money. Refund it or post the charge it covers.'),
                    default => __('The audit does not touch this folio. Close it after settling the balance.'),
                });
            }
        }

        return $groups;
    }

    private function money(?string $currency, BigDecimal $amount): string
    {
        $formatted = preg_replace('/(?<=\d)(?=(?:\d{3})+\.)/', ',', (string) $amount);

        return trim($currency.' '.$formatted);
    }
}
