<?php

declare(strict_types=1);

namespace App\Actions\Commissions;

use App\Data\Commissions\CommissionEntryInputData;
use App\Enums\Commissions\CommissionEntryType;
use App\Enums\Commissions\PayoutVoucherStatus;
use App\Exceptions\ActionRefused;
use App\Models\Commissions\PayoutVoucher;
use App\Models\Property\Property;
use App\Models\User;
use Brick\Money\Money;
use Illuminate\Support\Facades\DB;

final class AddVoucherAdjustment
{
    public function __construct(private PostCommissionEntry $post) {}

    public function __invoke(User $actor, Property $property, int $voucherId, Money $amount, string $reason, string $requestId): PayoutVoucher
    {
        return DB::transaction(function () use ($actor, $property, $voucherId, $amount, $reason, $requestId): PayoutVoucher {
            $voucher = PayoutVoucher::query()->where('property_id', $property->id)->lockForUpdate()->findOrFail($voucherId);
            if ($voucher->status !== PayoutVoucherStatus::Draft) {
                throw ActionRefused::because(__('Only draft vouchers accept adjustments. Open a draft voucher.'), 'not_draft');
            }

            $entry = ($this->post)($property, new CommissionEntryInputData(
                CommissionEntryType::Adjustment, $amount, idempotencyKey: 'adjustment:'.$voucher->id.':'.$requestId, reason: $reason,
            ), $actor);
            if (! $entry->wasRecentlyCreated) {
                return $voucher;
            }
            DB::table('payout_voucher_entries')->insert([
                'property_id' => $property->id,
                'payout_voucher_id' => $voucher->id,
                'commission_entry_id' => $entry->id,
            ]);
            $voucher->update(['amount' => (string) $amount->getAmount()->plus($voucher->amount)]);

            return $voucher;
        });
    }
}
