<?php

declare(strict_types=1);

namespace App\Actions\Catalogues;

use App\Exceptions\ActionRefused;
use App\Models\Property\Property;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class ReorderPaymentMethods
{
    /**
     * Set the display order of the visible active payment methods.
     *
     * @param  list<int>  $orderedIds
     */
    public function __invoke(Property $property, User $actor, array $orderedIds): void
    {
        DB::transaction(function () use ($property, $actor, $orderedIds): void {
            $property = Property::query()->lockForUpdate()->findOrFail($property->id);
            $active = $property->paymentMethods()->visible()->active()->lockForUpdate()->orderBy('position')->orderBy('id')->pluck('id')->all();

            if (count($orderedIds) !== count($active) || array_diff($orderedIds, $active) !== [] || array_diff($active, $orderedIds) !== []) {
                throw ActionRefused::because(
                    __('The list changed. Reload the page and try again.'),
                    'payment_method_order_changed',
                );
            }

            if ($active === $orderedIds) {
                return;
            }

            foreach ($orderedIds as $index => $id) {
                $property->paymentMethods()->whereKey($id)->update(['position' => $index + 1]);
            }

            activity()
                ->performedOn($property)
                ->causedBy($actor)
                ->event('payment_method.reordered')
                ->withProperties(['property_id' => $property->id, 'order' => $orderedIds])
                ->tap(fn ($activity) => $activity->property_id = $property->id)
                ->log('Payment methods reordered');
        });
    }
}
