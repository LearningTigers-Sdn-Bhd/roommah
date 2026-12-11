<?php

declare(strict_types=1);

namespace App\Actions\Catalogues;

use App\Models\Catalogues\ChargeItem;
use App\Models\Catalogues\TransactionCode;
use App\Models\Property\Property;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class UpdateChargeItem
{
    public function __construct(
        private SyncChargeItemChildPrices $syncChildPrices,
        private RecordTransactionCodeVersion $recordVersion,
    ) {}

    /**
     * Save a charge item and its own code. A reactivated item returns at the end of the active list.
     * Every item may change its code, but a system item keeps the category of its system code.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function __invoke(User $actor, ChargeItem $chargeItem, array $attributes): bool
    {
        try {
            return DB::transaction(fn (): bool => $this->save($actor, $chargeItem, $attributes));
        } catch (QueryException $exception) {
            if ($exception->getCode() !== '23505') {
                throw $exception;
            }

            throw ValidationException::withMessages([
                'code' => __('This name or code was just taken. Reload and try again.'),
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function save(User $actor, ChargeItem $chargeItem, array $attributes): bool
    {
        // Saving age groups locks the property too, so a new group never misses its child price.
        Property::query()->whereKey($chargeItem->property_id)->lockForUpdate()->firstOrFail();
        $chargeItem = ChargeItem::query()->lockForUpdate()->findOrFail($chargeItem->id);
        $transactionCode = TransactionCode::query()->lockForUpdate()->findOrFail($chargeItem->transaction_code_id);

        $attributes += [
            'auto_add' => $chargeItem->auto_add,
            'auto_add_channels' => $chargeItem->auto_add_channels,
            'housekeeping_item' => $chargeItem->housekeeping_item,
        ];

        if (! $chargeItem->active && $attributes['active']) {
            $attributes['position'] = ((int) ChargeItem::query()
                ->where('property_id', $chargeItem->property_id)
                ->active()
                ->max('position')) + 1;
        }

        if ($attributes['default_amount'] === null) {
            $attributes['allow_override'] = true;
            $attributes['auto_add'] = false;
        }

        if (! $attributes['auto_add']) {
            $attributes['auto_add_channels'] = false;
        }

        $transactionCode->fill([
            'name' => $attributes['name'],
            'code' => $attributes['code'],
            'active' => $attributes['active'],
        ]);

        if ($transactionCode->system_key === null) {
            $transactionCode->category = $attributes['category'];
        }

        $childPrices = $attributes['child_prices'] ?? null;
        $taxIds = null;
        if (array_key_exists('tax_ids', $attributes)) {
            $taxIds = [];
            foreach ((array) $attributes['tax_ids'] as $id) {
                $taxIds[] = (int) $id;
            }
        }
        unset($attributes['code'], $attributes['category'], $attributes['child_prices'], $attributes['tax_ids']);

        $chargeItem->fill($attributes);
        if ($childPrices !== null) {
            $chargeItem->needs_child_price_review = false;
        }

        $taxesChanged = $taxIds !== null && $this->taxIds($chargeItem) !== $this->sorted($taxIds);
        $changes = array_keys([...$transactionCode->getDirty(), ...$chargeItem->getDirty()]);
        if (($this->syncChildPrices)($chargeItem, $childPrices)) {
            $changes[] = 'child_prices';
        }
        if ($taxesChanged) {
            $changes[] = 'taxes';
        }

        if ($changes === []) {
            return false;
        }

        ($this->recordVersion)($actor, $transactionCode);
        $transactionCode->save();
        $chargeItem->save();
        if ($taxesChanged) {
            $chargeItem->taxes()->sync($taxIds);
        }

        activity()
            ->performedOn($chargeItem)
            ->causedBy($actor)
            ->event('charge_item.updated')
            ->withProperties([
                'property_id' => $chargeItem->property_id,
                'changed' => array_values(array_unique($changes)),
            ])
            ->tap(fn ($activity) => $activity->property_id = $chargeItem->property_id)
            ->log('Charge item updated');

        return true;
    }

    /**
     * @param  list<int>  $ids
     * @return list<int>
     */
    private function sorted(array $ids): array
    {
        sort($ids);

        return $ids;
    }

    /**
     * @return list<int>
     */
    private function taxIds(ChargeItem $chargeItem): array
    {
        $ids = $chargeItem->taxes()->pluck('taxes.id')->map(static fn (mixed $id): int => (int) $id)->all();
        sort($ids);

        return $ids;
    }
}
