<?php

declare(strict_types=1);

namespace App\Actions\Commissions;

use App\Data\Commissions\CommissionEntryInputData;
use App\Exceptions\ActionRefused;
use App\Models\Commissions\CommissionEntry;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\Folio\OpenBusinessDate;
use Illuminate\Support\Facades\DB;

final class PostCommissionEntry
{
    public function __construct(private OpenBusinessDate $businessDate) {}

    public function __invoke(Property $property, CommissionEntryInputData $data, ?User $actor = null): CommissionEntry
    {
        return DB::transaction(function () use ($property, $data, $actor): CommissionEntry {
            $postedOn = $this->businessDate->lockForProperty($property->id);
            if ($postedOn === null) {
                throw ActionRefused::because(__('No business date is open. Open a business date before posting commissions.'), 'business_date_closed');
            }

            if ($data->amount->getCurrency()->getCurrencyCode() !== $property->settings->currency) {
                throw ActionRefused::because(__('Use the property currency for commission entries.'), 'commission_currency_mismatch');
            }

            $attributes = [
                'reservation_id' => $data->reservationId,
                'type' => $data->type,
                'service' => $data->service,
                'base_amount' => $data->baseAmount,
                'rate' => $data->rate,
                'amount' => (string) $data->amount->getAmount(),
                'business_date' => $postedOn,
                'due_date' => $data->dueDate ?? $postedOn,
                'gateway_payment_id' => $data->gatewayPaymentId,
                'gateway_refund_id' => $data->gatewayRefundId,
                'reverses_entry_id' => $data->reversesEntryId,
                'reason' => $data->reason,
                'created_by' => $actor?->id,
            ];

            $key = ['property_id' => $property->id, 'idempotency_key' => $data->idempotencyKey];

            return $data->idempotencyKey === null
                ? CommissionEntry::query()->create($key + $attributes)
                : CommissionEntry::query()->firstOrCreate($key, $attributes);
        });
    }
}
