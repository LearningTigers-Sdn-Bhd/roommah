<?php

declare(strict_types=1);

namespace App\Services\Reservations;

use App\Enums\Catalogues\TransactionKind;
use App\Enums\Folio\FolioStatus;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\Reservations\Reservation;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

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
     * @return list<array{kind: string, amount: string, amount_due: string, due_at: CarbonImmutable, paid: bool, overdue: bool}>
     */
    public function stages(Reservation $reservation, CarbonImmutable $now): array
    {
        if ($reservation->deposit_due_at === null || $reservation->deposit_percent === null) {
            return [];
        }

        $totals = $this->totals($reservation);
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
     * @return array{kind: string, amount_due: string, due_at: CarbonImmutable, overdue: bool}|null
     */
    public function nextDue(Reservation $reservation, CarbonImmutable $now): ?array
    {
        foreach ($this->stages($reservation, $now) as $stage) {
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
        $folios = Folio::query()
            ->where('property_id', $reservation->property_id)
            ->where('reservation_id', $reservation->id)
            ->where('payer_company_id', $reservation->company_id)
            ->where('status', '<>', FolioStatus::Voided->value)
            ->pluck('id')
            ->map(intval(...))
            ->all();

        if ($folios === []) {
            return ['total' => '0.00', 'paid' => '0.00'];
        }

        // Charges not posted yet count too, or nothing would be due before check-in.
        $reservation->loadMissing('property.settings');
        $projection = $this->scheduledRows->forReservation($reservation->property, $reservation);
        $charges = BigDecimal::zero();

        foreach ($folios as $folioId) {
            $charges = $charges->plus($projection->totalForFolio($folioId, null));
        }

        $payments = BigDecimal::zero();

        $lines = FolioLine::query()
            ->where('property_id', $reservation->property_id)
            ->whereIn('folio_id', $folios)
            ->get(['kind', 'amount']);

        foreach ($lines as $line) {
            if ($line->kind === TransactionKind::Payment) {
                $payments = $payments->minus((string) $line->amount);

                continue;
            }

            $charges = $charges->plus((string) $line->amount);
        }

        return [
            'total' => (string) $charges->toScale(2),
            'paid' => (string) BigDecimal::max($payments, BigDecimal::zero())->toScale(2),
        ];
    }
}
