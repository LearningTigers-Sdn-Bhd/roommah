<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Enums\Catalogues\SystemTransactionCode as Code;
use App\Enums\Catalogues\TransactionCategory;
use App\Enums\Catalogues\TransactionKind;
use App\Models\Folio\FolioLine;
use App\Models\Property\Property;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The one definition of "revenue lines" for every report: the folio lines of a property posted in a date range, joined
 * to their transaction code, without payments and without the Opening balance code. A line counts on its posting date,
 * so a reversal reduces the date it was posted on. Reports group, sum and bucket from this builder; they never write.
 */
final class RevenueLedger
{
    /**
     * @return Builder<FolioLine>
     */
    public function lines(Property $property, CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        return FolioLine::query()
            ->join('folios', 'folios.id', '=', 'folio_lines.folio_id')
            ->where('folios.property_id', $property->id)
            ->where('folio_lines.property_id', $property->id)
            ->whereNotIn('folio_lines.transaction_code_id', $this->openingBalanceCodes($property))
            ->whereBetween('folio_lines.posting_date', [$from->toDateString(), $to->toDateString()]);
    }

    /**
     * One row for each date and transaction code that has lines, oldest first. Payments are not revenue and are left
     * out.
     *
     * @return list<array{date: string, code_id: int, amount: string, line_count: int, quantity: int}>
     */
    public function between(Property $property, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return array_values(FolioLine::query()
            ->join('folios', 'folios.id', '=', 'folio_lines.folio_id')
            ->join('transaction_codes', fn ($join) => $join->on('transaction_codes.id', '=', 'folio_lines.transaction_code_id')->on('transaction_codes.property_id', '=', 'folio_lines.property_id'))
            ->where('folios.property_id', $property->id)
            ->where('folio_lines.property_id', $property->id)
            ->where('folio_lines.kind', '!=', TransactionKind::Payment->value)
            ->whereRaw('transaction_codes.system_key IS DISTINCT FROM ?', [Code::OpeningBalance->value])
            ->whereBetween('folio_lines.posting_date', [$from->toDateString(), $to->toDateString()])
            ->groupBy('folio_lines.posting_date', 'folio_lines.transaction_code_id')
            ->orderBy('folio_lines.posting_date')
            ->orderBy('folio_lines.transaction_code_id')
            ->selectRaw('folio_lines.posting_date as date, folio_lines.transaction_code_id as code_id, SUM(folio_lines.amount) as amount, COUNT(*) as line_count, SUM(CASE WHEN folio_lines.kind = ? THEN (CASE WHEN folio_lines.reversal_of_id IS NULL THEN folio_lines.quantity ELSE -folio_lines.quantity END) ELSE 0 END) as quantity', [TransactionKind::Charge->value])
            ->toBase()
            ->get()
            ->map(static fn (object $row): array => [
                'date' => (string) $row->date,
                'code_id' => (int) $row->code_id,
                'amount' => (string) $row->amount,
                'line_count' => (int) $row->line_count,
                'quantity' => (int) $row->quantity,
            ])
            ->all());
    }

    /**
     * The net revenue of one system code and the discount lines under its charges, for each date that has any.
     *
     * @return array<string, string>
     */
    public function codeRevenueBetween(Property $property, Code $system, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $codeIds = array_values(array_map(intval(...), DB::table('transaction_codes')->where('property_id', $property->id)
            ->where('system_key', $system->value)->pluck('id')->all()));

        return $this->revenueOfCodesBetween($property, $codeIds, $from, $to);
    }

    /**
     * The net revenue of some codes and the discount lines under their charges, for each date that has any.
     *
     * @param  list<int>  $codeIds
     * @return array<string, string>
     */
    public function revenueOfCodesBetween(Property $property, array $codeIds, CarbonImmutable $from, CarbonImmutable $to): array
    {
        if ($codeIds === []) {
            return [];
        }

        $rows = $this->lines($property, $from, $to)
            ->where('folio_lines.kind', '!=', TransactionKind::Payment->value)
            ->leftJoin('folio_lines as parent_lines', 'parent_lines.id', '=', 'folio_lines.parent_line_id')
            ->where(fn (Builder $query) => $query
                ->whereIn('folio_lines.transaction_code_id', $codeIds)
                ->orWhere(fn (Builder $discounts) => $discounts
                    ->where('folio_lines.kind', TransactionKind::Adjustment->value)
                    ->whereIn('parent_lines.transaction_code_id', $codeIds)))
            ->groupBy('folio_lines.posting_date')
            ->selectRaw('folio_lines.posting_date as date, SUM(folio_lines.amount) as amount')
            ->toBase()
            ->get();

        $byDate = [];
        foreach ($rows as $row) {
            $byDate[(string) $row->date] = (string) $row->amount;
        }

        return $byDate;
    }

    /**
     * The lines summed for each date, kind, category and system key: the input of the daily report buckets.
     *
     * @return list<array{date: string, kind: string, category: string, system_key: string|null, code_id: int, amount: string}>
     */
    public function bucketLinesBetween(Property $property, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return array_values($this->lines($property, $from, $to)
            ->join('transaction_codes', fn ($join) => $join->on('transaction_codes.id', '=', 'folio_lines.transaction_code_id')->on('transaction_codes.property_id', '=', 'folio_lines.property_id'))
            ->where('folio_lines.kind', '!=', TransactionKind::Payment->value)
            ->groupBy('folio_lines.posting_date', 'folio_lines.kind', 'folio_lines.transaction_code_id', 'transaction_codes.category', 'transaction_codes.system_key')
            ->orderBy('folio_lines.posting_date')
            ->selectRaw('folio_lines.posting_date as date, folio_lines.kind as kind, folio_lines.transaction_code_id as code_id, transaction_codes.category as category, transaction_codes.system_key as system_key, SUM(folio_lines.amount) as amount')
            ->toBase()
            ->get()
            ->map(static fn (object $row): array => [
                'date' => (string) $row->date,
                'kind' => (string) $row->kind,
                'category' => (string) $row->category,
                'system_key' => $row->system_key === null ? null : (string) $row->system_key,
                'code_id' => (int) $row->code_id,
                'amount' => (string) $row->amount,
            ])
            ->all());
    }

    /**
     * The number of distinct reservations with a Charge or Adjustment line for each date, or each month.
     *
     * @return array<string, int>
     */
    public function bookingCountsBetween(Property $property, CarbonImmutable $from, CarbonImmutable $to, bool $byMonth = false): array
    {
        $pairs = $this->lines($property, $from, $to)
            ->whereIn('folio_lines.kind', [TransactionKind::Charge->value, TransactionKind::Adjustment->value])
            ->distinct()
            ->select(['folio_lines.posting_date', 'folios.reservation_id'])
            ->toBase()
            ->get();

        $ids = [];
        foreach ($pairs as $pair) {
            $key = CarbonImmutable::parse((string) $pair->posting_date)->format($byMonth ? 'Y-m' : 'Y-m-d');
            $ids[$key][(int) $pair->reservation_id] = true;
        }

        return array_map(static fn (array $set): int => count($set), $ids);
    }

    /**
     * The money received on each date: the payment lines shown positive, so a refund reduces it. A City ledger
     * settlement is left out.
     *
     * @return array<string, string>
     */
    public function receiptsBetween(Property $property, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return $this->lines($property, $from, $to)
            ->join('transaction_codes', fn ($join) => $join->on('transaction_codes.id', '=', 'folio_lines.transaction_code_id')->on('transaction_codes.property_id', '=', 'folio_lines.property_id'))
            ->where('folio_lines.kind', TransactionKind::Payment->value)
            ->where('transaction_codes.category', '!=', TransactionCategory::DirectBill->value)
            ->groupBy('folio_lines.posting_date')
            ->selectRaw('folio_lines.posting_date as date, -SUM(folio_lines.amount) as amount')
            ->toBase()
            ->get()
            ->mapWithKeys(static fn (object $row): array => [(string) $row->date => (string) $row->amount])
            ->all();
    }

    /**
     * @return \Illuminate\Database\Query\Builder
     */
    private function openingBalanceCodes(Property $property)
    {
        return DB::table('transaction_codes')->where('property_id', $property->id)->where('system_key', Code::OpeningBalance->value)->select('id');
    }
}
