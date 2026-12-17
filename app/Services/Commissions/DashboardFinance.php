<?php

declare(strict_types=1);

namespace App\Services\Commissions;

use App\Data\Commissions\DashboardFinanceData;
use App\Enums\Commissions\CommissionEntryType;
use App\Enums\Commissions\CommissionService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class DashboardFinance
{
    public function __construct(private readonly CommissionTotals $totals, private readonly PayoutCycle $cycle) {}

    /** @return list<DashboardFinanceData> */
    public function __invoke(): array
    {
        $cards = $this->totals->for();
        if ($cards === []) {
            return [];
        }

        $current = $this->cycle->today()->startOfMonth();
        $start = $current->subMonths(5);
        $rows = $this->monthlyRevenue($start, $current->endOfMonth());
        $result = [];
        foreach ($cards as $card) {
            $months = [];
            for ($date = $start; $date <= $current; $date = $date->addMonth()) {
                $key = $date->format('Y-m');
                $row = $rows[$card->currency][$key] ?? null;
                $months[] = [
                    'month' => $key,
                    'bookingEngine' => $row->booking_engine ?? '0.00',
                    'channelManager' => $row->channel_manager ?? '0.00',
                    'total' => $row->total ?? '0.00',
                ];
            }
            $result[] = new DashboardFinanceData($card->currency, $card->immediatePayable, $card->payableOn, $months);
        }

        return $result;
    }

    /** @return array<string, array<string, \stdClass>> */
    private function monthlyRevenue(CarbonImmutable $start, CarbonImmutable $end): array
    {
        // Match the commission ledger: fees are negative, reversals positive, grouped by due date.
        $rows = DB::table('commission_entries as entry')
            ->join('property_settings as settings', 'settings.property_id', '=', 'entry.property_id')
            ->where('entry.type', CommissionEntryType::Commission->value)
            ->whereBetween('entry.due_date', [$start->toDateString(), $end->toDateString()])
            ->select('settings.currency')
            ->selectRaw("to_char(entry.due_date, 'YYYY-MM') as month, (-sum(entry.amount))::text as total")
            ->selectRaw('coalesce(-sum(entry.amount) filter (where entry.service = ?), 0.00)::text as booking_engine', [CommissionService::BookingEngine->value])
            ->selectRaw('coalesce(-sum(entry.amount) filter (where entry.service = ?), 0.00)::text as channel_manager', [CommissionService::ChannelManager->value])
            ->groupBy('settings.currency', 'month')->get();

        $byMonth = [];
        foreach ($rows as $row) {
            $byMonth[$row->currency][$row->month] = $row;
        }

        return $byMonth;
    }
}
