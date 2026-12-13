<?php

declare(strict_types=1);

namespace App\Services\FrontDesk;

use App\Enums\Catalogues\SystemTransactionCode;
use App\Enums\Staff\PermissionEnum;
use App\Models\Catalogues\ChargeItem;
use App\Models\Property\Property;
use App\Models\Reservations\ReservationUnit;
use App\Models\User;
use App\Services\Catalogues\TaxCalculator;
use App\Services\Reservations\UnitNationality;
use Brick\Money\Money;

final class DamageChargeItem
{
    public function __construct(
        private TaxCalculator $taxCalculator,
        private UnitNationality $unitNationality,
    ) {}

    public function for(Property $property): ?ChargeItem
    {
        return ChargeItem::query()
            ->where('property_id', $property->id)
            ->active()
            ->whereHas('transactionCode', static fn ($q) => $q->where('system_key', SystemTransactionCode::DamageRevenue->value))
            ->first();
    }

    public function offeredTo(Property $property, User $user): ?ChargeItem
    {
        return $user->can(PermissionEnum::FolioPostCharge->value) ? $this->for($property) : null;
    }

    public function total(ChargeItem $item, ReservationUnit $unit, string $amount): ?string
    {
        $property = $unit->property()->with('settings')->firstOrFail();
        $currency = $property->settings->currency ?? 'MYR';
        $tax = $this->taxCalculator->calculate(
            $property,
            $item->transactionCode,
            Money::of($amount, $currency),
            '1',
            $this->unitNationality->for($unit),
        );

        return $tax->isCalculated() && $tax->grossAmount !== null
            ? (string) $tax->grossAmount->getAmount()
            : null;
    }
}
