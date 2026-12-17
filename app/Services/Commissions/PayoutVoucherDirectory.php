<?php

declare(strict_types=1);

namespace App\Services\Commissions;

use App\Enums\Commissions\PayoutVoucherStatus;
use App\Models\Property\Property;
use App\Support\SearchPattern;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use stdClass;

final class PayoutVoucherDirectory
{
    /** @return LengthAwarePaginator<int, stdClass> */
    public function page(?Property $property, int $perPage = 25, ?string $search = null, ?string $status = null): LengthAwarePaginator
    {
        return $this->query($property)
            ->join('properties as property', 'property.id', '=', 'voucher.property_id')
            ->when($status, fn (Builder $query) => $query->where('voucher.status', $status))
            ->when($search, fn (Builder $query, string $term) => $query->where(fn (Builder $match) => $match
                ->where('voucher.number', 'ilike', SearchPattern::contains($term))
                ->orWhere('property.name', 'ilike', SearchPattern::contains($term))))
            ->select([
                'voucher.id', 'voucher.property_id', 'voucher.number', 'voucher.period_start', 'voucher.period_end',
                'voucher.due_on', 'voucher.status', 'voucher.paid_on', 'settings.currency', 'property.name as property_name',
            ])->selectRaw('voucher.amount::text as amount')
            ->orderBy('settings.currency')->orderByDesc('voucher.period_end')->orderByDesc('voucher.id')->paginate($perPage)->withQueryString();
    }

    /** @return list<array{currency: string, status: string, amount: string}> */
    public function totals(?Property $property): array
    {
        $totals = $this->query($property)->select('settings.currency', 'voucher.status')->selectRaw('sum(voucher.amount)::text as amount')
            ->groupBy('settings.currency', 'voucher.status')->orderBy('settings.currency')->orderBy('voucher.status')->get()
            ->map(static fn (stdClass $row): array => ['currency' => (string) $row->currency, 'status' => (string) $row->status, 'amount' => (string) $row->amount]);

        return array_values($totals->all());
    }

    private function query(?Property $property): Builder
    {
        $query = DB::table('payout_vouchers as voucher')->join('property_settings as settings', 'settings.property_id', '=', 'voucher.property_id');
        if ($property !== null) {
            $query->where('voucher.property_id', $property->id)->where('voucher.status', '<>', PayoutVoucherStatus::Draft->value);
        }

        return $query;
    }
}
