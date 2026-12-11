<?php

declare(strict_types=1);

namespace App\Actions\Catalogues;

use App\Models\Catalogues\TransactionCode;
use App\Models\Catalogues\TransactionCodeVersion;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\BusinessDates\CurrentBusinessDate;
use App\Services\BusinessDates\PropertyToday;

/**
 * Records the code and name a transaction code had from a business date.
 *
 * Call it with the unsaved, changed code, inside the caller's transaction.
 * It writes nothing when neither the code nor the name changed.
 */
final class RecordTransactionCodeVersion
{
    public function __construct(
        private CurrentBusinessDate $currentBusinessDate,
        private PropertyToday $propertyToday,
    ) {}

    public function __invoke(?User $actor, TransactionCode $transactionCode): void
    {
        if (! $transactionCode->exists || ! $transactionCode->isDirty(['code', 'name'])) {
            return;
        }

        $property = Property::query()->with('settings')->findOrFail($transactionCode->property_id);
        $effectiveFrom = ($this->currentBusinessDate->date($property) ?? $this->propertyToday->date($property))->toDateString();
        $timeZone = $property->settings->time_zone ?? (string) config('app.timezone');
        $createdOn = $transactionCode->created_at?->setTimezone($timeZone)->toDateString();

        if ($createdOn !== null && $createdOn < $effectiveFrom && ! $transactionCode->versions()->exists()) {
            TransactionCodeVersion::query()->create([
                'property_id' => $transactionCode->property_id,
                'transaction_code_id' => $transactionCode->id,
                'code' => (string) $transactionCode->getOriginal('code'),
                'name' => (string) $transactionCode->getOriginal('name'),
                'effective_from' => $createdOn,
                'changed_by_id' => null,
            ]);
        }

        TransactionCodeVersion::query()->updateOrCreate(
            [
                'transaction_code_id' => $transactionCode->id,
                'effective_from' => $effectiveFrom,
            ],
            [
                'property_id' => $transactionCode->property_id,
                'code' => $transactionCode->code,
                'name' => $transactionCode->name,
                'changed_by_id' => $actor?->id,
            ],
        );
    }
}
