<?php

declare(strict_types=1);

namespace App\Actions\Owners;

use App\Enums\Owners\OwnerPaymentStatus;
use App\Enums\Owners\OwnerStatementStatus;
use App\Exceptions\ActionRefused;
use App\Models\Owners\OwnerPayment;
use App\Models\Owners\OwnerStatement;
use App\Models\Owners\UnitOwner;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\BusinessDates\PropertyToday;
use App\Services\Owners\OwnerPaymentReader;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class RecordOwnerPayment
{
    public function __construct(
        private readonly OwnerPaymentReader $payments,
        private readonly PropertyToday $propertyToday,
        private readonly LogOwnerEvent $log,
    ) {}

    /**
     * Adds one entry to the payment history of an owner's month. Nothing is updated: the newest entry is where the
     * payment stands, and a mistake is corrected by a newer entry. The entry belongs to the owner and the month, so it
     * outlives reissued statements. Money never moves from here: this only records what staff did outside the system.
     *
     * @param  array{status: OwnerPaymentStatus, amount: ?string, paid_on: ?CarbonImmutable, method: ?string, reference: ?string, note: ?string}  $data
     * @return bool false when the entry repeats the newest one, so a double click records nothing
     */
    public function __invoke(User $actor, Property $property, UnitOwner $unitOwner, CarbonImmutable $month, array $data): bool
    {
        return DB::transaction(function () use ($actor, $property, $unitOwner, $month, $data): bool {
            $owner = UnitOwner::query()->where('property_id', $property->id)->lockForUpdate()->with('bankAccount')->findOrFail($unitOwner->id);
            $statement = OwnerStatement::query()->where('property_id', $property->id)->where('unit_owner_id', $owner->id)
                ->forMonth($month)->orderByDesc('revision')->first();

            if (! $statement instanceof OwnerStatement || $statement->status !== OwnerStatementStatus::Issued) {
                throw ActionRefused::because(__('Issue the statement before you record a payment.'), 'payment_no_statement');
            }

            $status = $data['status'];
            $current = $this->payments->history($owner, $month)->first();

            $this->check($statement, $property, $status, $data, $current);

            $entry = $this->entry($actor, $property, $owner, $month, $status, $data);

            if ($current instanceof OwnerPayment && $this->repeats($current, $entry)) {
                return false;
            }

            $entry->save();

            ($this->log)($owner, $actor, $property->id, 'owner-payment.recorded', 'Owner payment recorded', [
                'month' => $month->format('Y-m'),
                'status' => $status->value,
                'amount' => $entry->amount,
                'reference' => $entry->reference,
            ]);

            return true;
        });
    }

    /**
     * @param  array{status: OwnerPaymentStatus, amount: ?string, paid_on: ?CarbonImmutable, method: ?string, reference: ?string, note: ?string}  $data
     */
    private function check(OwnerStatement $statement, Property $property, OwnerPaymentStatus $status, array $data, ?OwnerPayment $current): void
    {
        if (! $status->canFollow($current?->status)) {
            throw ActionRefused::because(__('A paid month can only change by recording that the payment was returned.'), 'payment_transition');
        }

        if ($status->holdsMoney() && BigDecimal::of($statement->owner_amount)->isLessThanOrEqualTo(0)) {
            throw ActionRefused::because(__('There is nothing to pay on this statement.'), 'payment_nothing_due');
        }

        if ($data['amount'] !== null && BigDecimal::of($data['amount'])->isGreaterThan($statement->owner_amount)) {
            throw ActionRefused::because(__('The amount is more than the owner amount on the statement.'), 'payment_over');
        }

        if ($data['paid_on'] !== null && $data['paid_on']->greaterThan($this->propertyToday->date($property))) {
            throw ActionRefused::because(__('The payment date cannot be in the future.'), 'payment_future');
        }
    }

    /**
     * @param  array{status: OwnerPaymentStatus, amount: ?string, paid_on: ?CarbonImmutable, method: ?string, reference: ?string, note: ?string}  $data
     */
    private function entry(User $actor, Property $property, UnitOwner $owner, CarbonImmutable $month, OwnerPaymentStatus $status, array $data): OwnerPayment
    {
        $entry = new OwnerPayment;
        $entry->forceFill([
            'property_id' => $property->id,
            'unit_owner_id' => $owner->id,
            'month' => $month->toDateString(),
            'status' => $status,
            'amount' => $data['amount'],
            'paid_on' => $data['paid_on']?->toDateString(),
            'method' => $data['method'],
            'reference' => $data['reference'],
            'note' => $data['note'],
            // The number is masked here, so no later bank change and no full number reaches a payment row.
            'bank_snapshot' => $status->holdsMoney() && $owner->bankAccount !== null ? [
                'bank_name' => $owner->bankAccount->bank_name,
                'account_name' => $owner->bankAccount->account_name,
                'account_number' => $owner->bankAccount->masked(),
            ] : null,
            'recorded_by' => $actor->id,
        ]);

        return $entry;
    }

    private function repeats(OwnerPayment $current, OwnerPayment $entry): bool
    {
        return $current->status === $entry->status
            && $current->amount === ($entry->amount === null ? null : BigDecimal::of($entry->amount)->toScale(2)->__toString())
            && $current->paid_on?->toDateString() === ($entry->paid_on instanceof CarbonImmutable ? $entry->paid_on->toDateString() : $entry->paid_on)
            && $current->method?->value === ($entry->method instanceof \BackedEnum ? $entry->method->value : $entry->method)
            && $current->reference === $entry->reference
            && $current->note === $entry->note;
    }
}
