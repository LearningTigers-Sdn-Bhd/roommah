<?php

declare(strict_types=1);

namespace App\Actions\Catalogues;

use App\Enums\Catalogues\SystemTransactionCode;
use App\Exceptions\ActionRefused;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class UpdateDayUseTaxes
{
    /**
     * Link the chosen taxes to the DAY_USE code. It never follows the Taxes tab.
     *
     * @param  list<int>  $taxIds  Validated tax ids from the property.
     */
    public function __invoke(Property $property, User $actor, array $taxIds): bool
    {
        return DB::transaction(function () use ($property, $actor, $taxIds): bool {
            $dayUse = $property->transactionCodes()
                ->where('system_key', SystemTransactionCode::DayUseRevenue->value)
                ->with('applicableTaxes')
                ->lockForUpdate()
                ->first();

            if ($dayUse === null) {
                throw ActionRefused::because(
                    __('The Day use transaction code is missing for this property. Run catalogue seeding and try again.'),
                    'transaction_code_missing',
                );
            }

            sort($taxIds);
            $current = array_values($dayUse->applicableTaxes
                ->pluck('id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->sort()
                ->all());

            if ($current === $taxIds) {
                return false;
            }

            $dayUse->applicableTaxes()->sync($taxIds);

            activity()
                ->performedOn($dayUse)
                ->causedBy($actor)
                ->event('day_use.taxes_updated')
                ->withProperties(['property_id' => $property->id, 'tax_ids' => $taxIds])
                ->tap(static function (Activity $activity) use ($property): void {
                    $activity->property_id = $property->id;
                })
                ->log('Day use taxes updated');

            return true;
        });
    }
}
