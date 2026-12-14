<?php

declare(strict_types=1);

namespace App\Actions\Commissions;

use App\Enums\Commissions\PayoutVoucherStatus;
use App\Exceptions\ActionRefused;
use App\Models\Commissions\PayoutVoucher;
use App\Models\Property\Property;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class MarkPayoutVoucherPaid
{
    public function __invoke(User $actor, Property $property, int $voucherId, CarbonImmutable $paidOn, string $reference): PayoutVoucher
    {
        return DB::transaction(function () use ($actor, $property, $voucherId, $paidOn, $reference): PayoutVoucher {
            $voucher = PayoutVoucher::query()->where('property_id', $property->id)->lockForUpdate()->findOrFail($voucherId);
            if ($voucher->status === PayoutVoucherStatus::Paid) {
                return $voucher;
            }
            if (! $voucher->status->canTransitionTo(PayoutVoucherStatus::Paid)) {
                throw ActionRefused::because(__('Approve this voucher before marking it paid.'), 'not_approved');
            }

            $voucher->update([
                'status' => PayoutVoucherStatus::Paid,
                'paid_by' => $actor->id,
                'paid_on' => $paidOn,
                'paid_reference' => $reference,
            ]);

            return $voucher;
        });
    }
}
