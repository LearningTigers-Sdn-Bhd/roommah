<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\Owners\OwnerPayment;
use App\Models\Owners\OwnerStatement;
use App\Models\Owners\PropertyCost;
use App\Models\Owners\RoomOwnerContract;
use App\Models\Owners\UnitOwner;
use App\Models\Owners\UnitOwnerBankAccount;
use App\Models\Owners\UnitOwnerUser;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\ServiceProvider;

final class OwnersServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Relation::morphMap([
            'unit_owner' => UnitOwner::class,
            'unit_owner_user' => UnitOwnerUser::class,
            'unit_owner_bank_account' => UnitOwnerBankAccount::class,
            'room_owner_contract' => RoomOwnerContract::class,
            'property_cost' => PropertyCost::class,
            'owner_statement' => OwnerStatement::class,
            'owner_payment' => OwnerPayment::class,
        ]);
    }
}
