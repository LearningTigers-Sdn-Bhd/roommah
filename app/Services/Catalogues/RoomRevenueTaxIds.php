<?php

declare(strict_types=1);

namespace App\Services\Catalogues;

use App\Enums\Catalogues\SystemTransactionCode;
use App\Models\Catalogues\RoomRevenuePolicy;
use App\Models\Property\Property;

/**
 * Reads which taxes a room revenue code uses. ROOM holds the Taxes tab selection.
 * A policy that follows the Taxes tab uses that selection; one with own_taxes uses its own code.
 */
final class RoomRevenueTaxIds
{
    /**
     * @return list<int>
     */
    public function forRoom(Property $property): array
    {
        return $this->linkedTo($property, SystemTransactionCode::RoomRevenue);
    }

    /**
     * @return list<int>
     */
    public function forPolicy(Property $property, RoomRevenuePolicy $policy): array
    {
        return $policy->own_taxes ? $this->linkedTo($property, $policy->code) : $this->forRoom($property);
    }

    /**
     * @return list<int>
     */
    public function linkedTo(Property $property, SystemTransactionCode $code): array
    {
        $transactionCode = $property->transactionCodes()
            ->where('system_key', $code->value)
            ->with('applicableTaxes')
            ->first();

        return array_values(($transactionCode->applicableTaxes ?? collect())
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->sort()
            ->all());
    }
}
