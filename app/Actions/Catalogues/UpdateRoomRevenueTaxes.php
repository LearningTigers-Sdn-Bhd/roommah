<?php

declare(strict_types=1);

namespace App\Actions\Catalogues;

use App\Enums\Catalogues\SystemTransactionCode;
use App\Exceptions\ActionRefused;
use App\Models\Catalogues\RoomRevenuePolicy;
use App\Models\Catalogues\TransactionCode;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class UpdateRoomRevenueTaxes
{
    /**
     * Link the same taxes to ROOM and to every policy code that follows the Taxes tab.
     * Policies with `own_taxes = true` and DAY_USE are untouched.
     *
     * @param  list<int>  $taxIds  Validated tax ids from the property.
     */
    public function __invoke(Property $property, User $actor, array $taxIds): bool
    {
        return DB::transaction(function () use ($property, $actor, $taxIds): bool {
            Property::query()->whereKey($property->id)->lockForUpdate()->firstOrFail();

            sort($taxIds);
            $changed = false;

            $ownTaxKeys = $property->roomRevenuePolicies()
                ->where('own_taxes', true)
                ->get()
                ->map(static fn (RoomRevenuePolicy $policy): string => $policy->code->value)
                ->all();

            $roomCodes = $property->transactionCodes()
                ->whereIn('system_key', SystemTransactionCode::roomRevenueKeys())
                ->whereNotIn('system_key', $ownTaxKeys)
                ->with('applicableTaxes')
                ->lockForUpdate()
                ->get();

            if (! $roomCodes->contains('system_key', SystemTransactionCode::RoomRevenue->value)) {
                throw ActionRefused::because(
                    __('The Room revenue transaction code is missing for this property. Run catalogue seeding and try again.'),
                    'transaction_code_missing',
                );
            }

            foreach ($roomCodes as $roomCode) {
                if ($this->taxIdsOf($roomCode) === $taxIds) {
                    continue;
                }

                $roomCode->applicableTaxes()->sync($taxIds);
                $changed = true;
            }

            if (! $changed) {
                return false;
            }

            activity()
                ->performedOn($property)
                ->causedBy($actor)
                ->event('room_revenue.taxes_updated')
                ->withProperties(['property_id' => $property->id, 'tax_ids' => $taxIds])
                ->tap(static function (Activity $activity) use ($property): void {
                    $activity->property_id = $property->id;
                })
                ->log('Room revenue taxes updated');

            return true;
        });
    }

    /**
     * @return list<int>
     */
    private function taxIdsOf(TransactionCode $transactionCode): array
    {
        return array_values($transactionCode->applicableTaxes
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->sort()
            ->all());
    }
}
