<?php

declare(strict_types=1);

namespace App\Actions\Commissions;

use App\Enums\Commissions\PayoutVoucherStatus;
use App\Exceptions\ActionRefused;
use App\Models\Commissions\PayoutVoucher;
use App\Models\Property\Property;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

final class ApprovePayoutVoucher
{
    public function __invoke(User $actor, Property $property, int $voucherId): PayoutVoucher
    {
        return DB::transaction(function () use ($actor, $property, $voucherId): PayoutVoucher {
            $voucher = PayoutVoucher::query()->where('property_id', $property->id)->lockForUpdate()->findOrFail($voucherId);
            if ($voucher->status === PayoutVoucherStatus::Approved) {
                return $voucher;
            }

            if (! $voucher->status->canTransitionTo(PayoutVoucherStatus::Approved)) {
                throw ActionRefused::because(__('Only draft vouchers can be approved. Open a draft voucher.'), 'not_draft');
            }

            $account = $property->bankAccounts()->active()->ordered()->first();
            if ($account === null && BigDecimal::of($voucher->amount)->isPositive()) {
                throw ActionRefused::because(__('Add an active property bank account before approving this voucher.'), 'no_bank_account');
            }

            $totals = DB::table('payout_voucher_entries as membership')->join('commission_entries as entry', 'entry.id', '=', 'membership.commission_entry_id')
                ->where('membership.property_id', $property->id)->where('membership.payout_voucher_id', $voucher->id)
                ->selectRaw('entry.type, entry.service, sum(entry.amount)::text as amount')->groupBy('entry.type', 'entry.service')->get();

            $voucher->update([
                'status' => PayoutVoucherStatus::Approved,
                'approved_by' => $actor->id,
                'approved_at' => now(),
                'snapshot' => [
                    'currency' => $property->settings->currency,
                    'bank_account' => $account?->only(['bank_name', 'account_name', 'account_number', 'swift_code']),
                    'totals' => $totals->all(),
                ],
            ]);

            return $voucher;
        });
    }
}
