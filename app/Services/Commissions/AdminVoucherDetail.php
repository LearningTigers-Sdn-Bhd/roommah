<?php

declare(strict_types=1);

namespace App\Services\Commissions;

use App\Models\Commissions\PayoutVoucher;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;

final class AdminVoucherDetail
{
    public function find(string $id): PayoutVoucher
    {
        $key = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($key === false) {
            throw (new ModelNotFoundException)->setModel(PayoutVoucher::class);
        }

        return PayoutVoucher::query()->findOrFail($key);
    }

    /** @return array<string, mixed> */
    public function props(string $id, int $perPage = 50): array
    {
        $voucher = $this->find($id);

        return [
            'voucher' => [
                'id' => $voucher->id,
                'number' => $voucher->number,
                'period_start' => $voucher->period_start->toDateString(),
                'period_end' => $voucher->period_end->toDateString(),
                'due_on' => $voucher->due_on->toDateString(),
                'amount' => (string) $voucher->amount,
                'status' => $voucher->status->value,
                'paid_on' => $voucher->paid_on?->toDateString(),
                'paid_reference' => $voucher->paid_reference,
                'currency' => $voucher->snapshot['currency'] ?? DB::table('property_settings')
                    ->where('property_id', $voucher->property_id)->value('currency'),
            ],
            'lines' => DB::table('payout_voucher_entries as membership')
                ->join('commission_entries as entry', 'entry.id', '=', 'membership.commission_entry_id')
                ->where('membership.property_id', $voucher->property_id)->where('membership.payout_voucher_id', $voucher->id)
                ->select(['entry.id', 'entry.reservation_id', 'entry.type', 'entry.service', 'entry.due_date', 'entry.reason'])
                ->selectRaw('entry.amount::text as amount')->orderBy('entry.id')->paginate($perPage),
        ];
    }
}
