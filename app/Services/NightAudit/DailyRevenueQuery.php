<?php

declare(strict_types=1);

namespace App\Services\NightAudit;

use App\Enums\Catalogues\SystemTransactionCode as Code;
use App\Enums\Catalogues\TransactionKind;
use App\Models\Property\Property;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class DailyRevenueQuery
{
    /** @return array{rows: array<int,array{amount:string,line_count:int}>,room:string,day:string} */
    public function forDate(Property $property, CarbonImmutable $date): array
    {
        // Keep discounts under their own code for reconciliation but attribute them to the parent for ADR.
        $rows = DB::table('folio_lines as l')
            ->join('transaction_codes as c', fn ($j) => $j->on('l.transaction_code_id', '=', 'c.id')->on('l.property_id', '=', 'c.property_id'))
            ->leftJoin('folio_lines as p', fn ($j) => $j->on('l.parent_line_id', '=', 'p.id')->on('l.property_id', '=', 'p.property_id'))
            ->leftJoin('transaction_codes as pc', fn ($j) => $j->on('p.transaction_code_id', '=', 'pc.id')->on('l.property_id', '=', 'pc.property_id'))
            ->where('l.property_id', $property->id)->where('l.posting_date', $date->toDateString())
            ->where('l.kind', '!=', TransactionKind::Payment->value)
            ->whereRaw('c.system_key IS DISTINCT FROM ?', [Code::OpeningBalance->value])
            ->groupBy('l.transaction_code_id')
            ->selectRaw('l.transaction_code_id, SUM(l.amount) amount, COUNT(*) line_count')
            ->selectRaw('SUM(l.amount) FILTER (WHERE c.system_key = ? OR (l.kind = ? AND pc.system_key = ?)) AS room',
                [Code::RoomRevenue->value, TransactionKind::Adjustment->value, Code::RoomRevenue->value])
            ->selectRaw('SUM(l.amount) FILTER (WHERE c.system_key = ? OR (l.kind = ? AND pc.system_key = ?)) AS day',
                [Code::DayUseRevenue->value, TransactionKind::Adjustment->value, Code::DayUseRevenue->value])->get();
        $room = $day = BigDecimal::zero();
        $byCode = [];
        foreach ($rows as $row) {
            $byCode[(int) $row->transaction_code_id] = ['amount' => (string) $row->amount, 'line_count' => (int) $row->line_count];
            $room = $room->plus($row->room ?? '0');
            $day = $day->plus($row->day ?? '0');
        }

        return ['rows' => $byCode, 'room' => (string) $room, 'day' => (string) $day];
    }
}
