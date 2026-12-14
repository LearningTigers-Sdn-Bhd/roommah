<?php

declare(strict_types=1);

namespace App\Actions\Transportation;

use App\Actions\Catalogues\CreateChargeItem;
use App\Actions\Catalogues\UpdateChargeItem;
use App\Enums\Catalogues\TransactionCategory;
use App\Models\Catalogues\ChargeItem;
use App\Models\Property\Property;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class CreateTransportFare
{
    public function __construct(
        private readonly CreateChargeItem $createChargeItem,
        private readonly UpdateChargeItem $updateChargeItem,
    ) {}

    /**
     * Creates a Transport charge item and sets its unit, fixed price, child prices and taxes in one transaction.
     * Transportation never writes `charge_items` directly.
     *
     * @param  array{name: string, code: string, charging_unit: string, default_amount: string, allow_override: bool, tax_ids: list<int>, child_prices: list<array{property_age_group_id: int, pricing: string, value: string|null}>|null}  $attributes
     */
    public function __invoke(Property $property, User $actor, array $attributes): ChargeItem
    {
        return DB::transaction(function () use ($property, $actor, $attributes): ChargeItem {
            $item = ($this->createChargeItem)($property, $actor, [
                'name' => $attributes['name'],
                'code' => $attributes['code'],
                'category' => TransactionCategory::Transport,
            ]);

            ($this->updateChargeItem)($actor, $item, [
                'name' => $attributes['name'],
                'code' => $attributes['code'],
                'category' => TransactionCategory::Transport,
                'description' => null,
                'default_amount' => $attributes['default_amount'],
                'charging_unit' => $attributes['charging_unit'],
                'allow_override' => $attributes['allow_override'],
                'auto_add' => false,
                'auto_add_channels' => false,
                'active' => true,
                'tax_ids' => $attributes['tax_ids'],
                'child_prices' => $attributes['child_prices'],
            ]);

            return $item->refresh();
        });
    }
}
