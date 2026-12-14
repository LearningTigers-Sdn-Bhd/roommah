<?php

declare(strict_types=1);

namespace App\Actions\Transportation;

use App\Actions\Catalogues\UpdateChargeItem;
use App\Enums\Catalogues\TransactionCategory;
use App\Exceptions\ActionRefused;
use App\Models\Catalogues\ChargeItem;
use App\Models\Transportation\TransportDeparture;
use App\Models\Transportation\TransportRoute;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class UpdateTransportFare
{
    public function __construct(private readonly UpdateChargeItem $updateChargeItem) {}

    /**
     * Saves a fare through `UpdateChargeItem`. A fare that an available route uses cannot be turned off, so a leg
     * never meets a route whose price is gone.
     *
     * @param  array<string, mixed>  $attributes  Name, code, unit, price, active, taxes and child prices of the fare Sheet.
     */
    public function __invoke(User $actor, ChargeItem $fare, array $attributes): bool
    {
        return DB::transaction(function () use ($actor, $fare, $attributes): bool {
            $locked = ChargeItem::query()->where('property_id', $fare->property_id)->lockForUpdate()->findOrFail($fare->id);

            if (! (bool) $attributes['active'] && $this->usedByAvailableRoute($locked)) {
                throw ActionRefused::because(__('This fare is used by an available route or departure. Change its fare first.'), 'fare_in_use');
            }

            return ($this->updateChargeItem)($actor, $locked, [...$attributes, 'category' => TransactionCategory::Transport, 'auto_add' => false]);
        });
    }

    private function usedByAvailableRoute(ChargeItem $fare): bool
    {
        return TransportRoute::query()
            ->where('property_id', $fare->property_id)
            ->where('active', true)
            ->where(fn ($routes) => $routes->where('per_person_charge_item_id', $fare->id)->orWhere('private_charge_item_id', $fare->id))
            ->exists() || TransportDeparture::query()->where('property_id', $fare->property_id)
            ->where('active', true)->where('charge_item_id', $fare->id)->exists();
    }
}
