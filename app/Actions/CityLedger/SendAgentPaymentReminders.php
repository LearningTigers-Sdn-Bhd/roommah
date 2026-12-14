<?php

declare(strict_types=1);

namespace App\Actions\CityLedger;

use App\Enums\Companies\CompanyUserStatus;
use App\Enums\Reservations\UnitStatus;
use App\Models\CityLedger\AgentPaymentReminder;
use App\Models\Companies\CompanyUser;
use App\Models\Reservations\Reservation;
use App\Notifications\CityLedger\AgentPaymentReminderNotification;
use App\Services\Reservations\AgentPaymentSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Emails the agents of bookings paid per booking: the schedule once after booking, a reminder when the first
 * unpaid stage is due within a day, and an overdue notice once. Each email is recorded in agent_payment_reminders,
 * so a repeated run sends nothing twice. A late payment is reminded and listed, never cancelled here.
 */
final class SendAgentPaymentReminders
{
    public function __construct(private AgentPaymentSchedule $schedule) {}

    public function __invoke(?CarbonImmutable $now = null): int
    {
        $now ??= now()->toImmutable();
        $sent = 0;

        Reservation::query()
            ->agentPaymentsOpen()
            ->with(['company', 'property.settings', 'units'])
            ->orderBy('id')
            ->chunkById(100, function ($reservations) use ($now, &$sent): void {
                foreach ($reservations as $reservation) {
                    $sent += $this->remind($reservation, $now);
                }
            });

        return $sent;
    }

    private function remind(Reservation $reservation, CarbonImmutable $now): int
    {
        $company = $reservation->company;
        $settings = $reservation->property->settings;

        if ($company === null || $settings === null || $company->direct_bill_enabled || ! $company->payment_schedule_enabled) {
            return 0;
        }

        $emails = $this->emailsOf($reservation);

        if ($emails === []) {
            return 0;
        }

        $next = $this->schedule->nextDue($reservation, $now);

        if ($next === null) {
            return 0;
        }

        $arrival = $reservation->units
            ->whereIn('status', UnitStatus::holdingInventory())
            ->min(static fn ($unit): string => $unit->arrival_date->toDateString());

        if ($arrival === null) {
            return 0;
        }

        $zone = $settings->time_zone;
        $due = static fn (CarbonImmutable $at): string => $at->setTimezone($zone)->format('j M Y, H:i');
        $toSend = [['all', 'schedule']];

        $kind = $next['overdue'] ? 'overdue' : ($now->greaterThanOrEqualTo($next['due_at']->subDay()) ? 'reminder' : null);

        if ($kind !== null) {
            $toSend[] = [$next['kind'], $kind];
        }

        $stages = array_map(fn (array $stage): array => [
            'label' => $this->schedule->label($stage['kind'], (int) $reservation->deposit_percent),
            'amount' => $stage['amount'],
            'due' => $due($stage['due_at']),
        ], $this->schedule->stages($reservation, $now));
        $sent = 0;

        foreach ($toSend as [$stage, $reminderKind]) {
            $row = ['reservation_id' => $reservation->id, 'stage' => $stage, 'kind' => $reminderKind];

            // The unique row is the claim: a second run loses the insert and sends nothing.
            if (AgentPaymentReminder::query()->insertOrIgnore([...$row, 'property_id' => $reservation->property_id, 'sent_at' => $now, 'created_at' => $now, 'updated_at' => $now]) === 0) {
                continue;
            }

            try {
                Notification::route('mail', $emails)->notify(new AgentPaymentReminderNotification(
                    kind: $reminderKind,
                    propertyName: $reservation->property->name,
                    propertyCode: $reservation->property->code,
                    reservationId: $reservation->id,
                    reference: $reservation->reference,
                    arrival: CarbonImmutable::parse($arrival)->format('j M Y'),
                    stages: $stages,
                    amountDue: $next['amount_due'],
                    dueText: $due($next['due_at']),
                    currency: (string) $settings->currency,
                ));
            } catch (Throwable $exception) {
                AgentPaymentReminder::query()->where($row)->delete();

                throw $exception;
            }

            $sent++;
        }

        return $sent;
    }

    /**
     * The company's contact email and its active portal logins.
     *
     * @return list<string>
     */
    private function emailsOf(Reservation $reservation): array
    {
        $company = $reservation->company;

        if ($company === null) {
            return [];
        }

        $logins = CompanyUser::query()
            ->where('company_id', $company->id)
            ->where('status', CompanyUserStatus::Active->value)
            ->with('user:id,email')
            ->get()
            ->map(static fn (CompanyUser $link): ?string => $link->user?->email)
            ->all();

        return array_values(array_unique(array_filter([$company->contact_email, ...$logins])));
    }
}
