<?php

declare(strict_types=1);

namespace App\Services\Reservations;

use App\Enums\Catalogues\TransactionKind;
use App\Enums\Folio\FolioStatus;
use App\Models\Folio\Folio;
use App\Models\Property\Property;
use App\Models\Reservations\Reservation;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

/**
 * The deposit and balance deadlines of a booking paid per booking, and each stage's amount and state. Deadlines
 * are wall-clock times in the property's time zone; amounts are worked out from the booking and its payments,
 * never stored. Reads only.
 */
final class AgentPaymentSchedule
{
    public function __construct(private ScheduledFolioRows $scheduledRows) {}

    /**
     * @param  array{percent: int, hours: int, days: int}  $terms
     * @return array{deposit_percent: int, deposit_due_at: CarbonImmutable, full_payment_due_at: CarbonImmutable|null}
     */
    public function deadlines(array $terms, CarbonImmutable $bookedAt, CarbonImmutable $arrival, string $timeZone, string $checkInTime): array
    {
        $zone = $timeZone;
        $booked = $bookedAt->setTimezone($zone);
        $arrivalAt = $arrival->setTimezone($zone)->setTimeFromTimeString($checkInTime);
        $cutAt = $arrivalAt->subMinutes(30);
        $depositDue = $booked->addHours($terms['hours'])->min($cutAt);

        if ($depositDue->lt($booked->addMinutes(30))) {
            $depositDue = $booked->addMinutes(30);
        }

        $fullDue = $arrival->setTimezone($zone)->subDays($terms['days'])->endOfDay();

        if ($terms['percent'] >= 100 || $fullDue->lte($depositDue)) {
            return [
                'deposit_percent' => 100,
                'deposit_due_at' => $depositDue,
                'full_payment_due_at' => null,
            ];
        }

        return [
            'deposit_percent' => $terms['percent'],
            'deposit_due_at' => $depositDue,
            'full_payment_due_at' => $fullDue,
        ];
    }

    /**
     * The stages of a booking with deadlines, each with what it asks for and how much is still missing.
     *
     * @param  array{total: string, paid: string}  $totals
     * @return list<array{kind: string, amount: string, amount_due: string, due_at: CarbonImmutable, paid: bool, overdue: bool}>
     */
    public function stages(Reservation $reservation, CarbonImmutable $now, array $totals): array
    {
        if ($reservation->deposit_due_at === null || $reservation->deposit_percent === null) {
            return [];
        }

        $total = BigDecimal::of($totals['total']);
        $paid = BigDecimal::of($totals['paid']);

        $deposit = $total->multipliedBy($reservation->deposit_percent)->dividedBy(100, 2, RoundingMode::Ceiling);
        $stages = [[
            'kind' => 'deposit',
            'amount' => (string) $deposit->toScale(2),
            'amount_due' => (string) BigDecimal::max($deposit->minus($paid), BigDecimal::zero())->toScale(2),
            'due_at' => $reservation->deposit_due_at,
            'paid' => $paid->isGreaterThanOrEqualTo($deposit),
            'overdue' => $paid->isLessThan($deposit) && $now->gt($reservation->deposit_due_at),
        ]];

        if ($reservation->full_payment_due_at !== null) {
            $stages[] = [
                'kind' => 'balance',
                'amount' => (string) $total->minus($deposit)->toScale(2),
                'amount_due' => (string) BigDecimal::max($total->minus($paid), BigDecimal::zero())->toScale(2),
                'due_at' => $reservation->full_payment_due_at,
                'paid' => $paid->isGreaterThanOrEqualTo($total),
                'overdue' => $paid->isLessThan($total) && $now->gt($reservation->full_payment_due_at),
            ];
        }

        return $stages;
    }

    public function label(string $kind, int $depositPercent): string
    {
        return $kind === 'deposit'
            ? __('Deposit :percent%', ['percent' => $depositPercent])
            : __('Balance');
    }

    /**
     * The first stage not paid, for the next reminder.
     *
     * @param  list<array{kind: string, amount: string, amount_due: string, due_at: CarbonImmutable, paid: bool, overdue: bool}>  $stages
     * @return array{kind: string, amount_due: string, due_at: CarbonImmutable, overdue: bool}|null
     */
    public function nextDue(array $stages): ?array
    {
        foreach ($stages as $stage) {
            if (! $stage['paid']) {
                return $stage;
            }
        }

        return null;
    }

    /**
     * What the company pays on the booking, and what it has paid on those folios.
     *
     * @return array{total: string, paid: string}
     */
    public function totals(Reservation $reservation): array
    {
        $reservation->loadMissing('property.settings');

        return $this->totalsFor($reservation->property, new Collection([$reservation]))[$reservation->id];
    }

    /**
     * @param  Collection<int, Reservation>  $reservations
     * @return array<int, array{total: string, paid: string}>
     */
    public function totalsFor(Property $property, Collection $reservations): array
    {
        $projections = $this->scheduledRows->forReservations($property, $reservations);
        $folios = Folio::query()
            ->where('property_id', $property->id)
            ->whereIn('reservation_id', $reservations->modelKeys())
            ->whereNotNull('payer_company_id')
            ->where('status', '<>', FolioStatus::Voided->value)
            ->with(['lines' => static fn ($lines) => $lines->where('property_id', $property->id)->select('folio_id', 'kind', 'amount')])
            ->get()
            ->groupBy('reservation_id');

        $totals = [];
        foreach ($reservations as $reservation) {
            $charges = BigDecimal::zero();
            $payments = BigDecimal::zero();

            foreach ($folios->get($reservation->id, []) as $folio) {
                if ($folio->payer_company_id !== $reservation->company_id) {
                    continue;
                }

                $charges = $charges->plus($projections[$reservation->id]->totalForFolio($folio->id, null));
                foreach ($folio->lines as $line) {
                    if ($line->kind === TransactionKind::Payment) {
                        $payments = $payments->minus((string) $line->amount);
                    } else {
                        $charges = $charges->plus((string) $line->amount);
                    }
                }
            }

            $totals[$reservation->id] = [
                'total' => (string) $charges->toScale(2),
                'paid' => (string) BigDecimal::max($payments, BigDecimal::zero())->toScale(2),
            ];
        }

        return $totals;
    }
}
