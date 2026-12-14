<?php

declare(strict_types=1);

namespace App\Actions\Commissions;

use App\Data\Commissions\CommissionEntryInputData;
use App\Models\Commissions\CommissionEntry;
use App\Models\Property\Property;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Money\Money;

final class ReverseCommissionEntry
{
    public function __construct(private PostCommissionEntry $post) {}

    public function __invoke(Property $property, int $entryId, ?User $actor = null): ?CommissionEntry
    {
        $entry = CommissionEntry::query()->where('property_id', $property->id)->findOrFail($entryId);
        if ($entry->reverses_entry_id !== null) {
            return null;
        }

        return ($this->post)($property, new CommissionEntryInputData(
            type: $entry->type,
            amount: Money::of($entry->amount, $property->settings->currency)->negated(),
            reservationId: $entry->reservation_id,
            service: $entry->service,
            baseAmount: $entry->base_amount === null ? null : (string) BigDecimal::of($entry->base_amount)->negated(),
            rate: $entry->rate,
            gatewayPaymentId: $entry->gateway_payment_id,
            gatewayRefundId: $entry->gateway_refund_id,
            reversesEntryId: $entry->id,
            idempotencyKey: 'reversal:'.$entry->id,
            reason: $entry->reason,
        ), $actor);
    }
}
