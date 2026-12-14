<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Data\Reports\ArrayReportRow;
use App\Data\Reports\ReportColumn;
use App\Data\Reports\ReportFilters;
use App\Data\Reports\ReportRow;
use App\Data\Reports\ReportTotals;
use App\Enums\Catalogues\PaymentMethodType;
use App\Enums\Payments\PaymentStatus;
use App\Enums\Reports\ColumnAlign;
use App\Enums\Reports\PageOrientation;
use App\Enums\Reports\ReportCategory;
use App\Enums\Reports\ReportKey;
use App\Models\Property\Property;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/**
 * The cash-up: one row for each staff member and payment method, with the Completed payments they took in, the
 * refunds they paid out and the net, by the posting date of the ledger line. It reads the same payments as the Payments
 * report, so its net equals the Payments total for the same dates. Old system payments are left out there too.
 */
final class CashUpReport extends AbstractReport implements HasTotals
{
    public function key(): ReportKey
    {
        return ReportKey::CashUp;
    }

    public function label(): string
    {
        return __('Cash-up');
    }

    public function category(): ReportCategory
    {
        return ReportCategory::Finance;
    }

    public function defaultOrientation(): PageOrientation
    {
        return PageOrientation::Portrait;
    }

    public function maxRangeDays(): int
    {
        return 366;
    }

    public function defaultSort(): string
    {
        return 'staff';
    }

    /** @return list<ReportColumn> */
    public function columns(Property $property): array
    {
        return [
            new ReportColumn('staff', __('Staff'), ColumnAlign::Left),
            new ReportColumn('method', __('Method'), ColumnAlign::Left),
            new ReportColumn('count', __('Count'), ColumnAlign::Right),
            new ReportColumn('in', __('In'), ColumnAlign::Right, money: true),
            new ReportColumn('out', __('Out'), ColumnAlign::Right, money: true),
            new ReportColumn('net', __('Net'), ColumnAlign::Right, money: true),
        ];
    }

    /**
     * @param  list<int|string>|null  $rowKeys  `{staff id}:{payment method id}` keys; a staff id of 0 is no staff.
     * @return list<ReportRow>
     */
    public function rows(Property $property, ReportFilters $filters, ?array $rowKeys = null): array
    {
        $wanted = $rowKeys === null ? null : array_flip(array_map(strval(...), $rowKeys));

        $groups = DB::table('payments')
            ->join('folio_lines', 'folio_lines.id', '=', 'payments.folio_line_id')
            ->join('payment_methods', 'payment_methods.id', '=', 'payments.payment_method_id')
            ->leftJoin('users', 'users.id', '=', 'payments.received_by')
            ->where('payments.property_id', $property->id)
            ->where('payments.status', PaymentStatus::Completed->value)
            ->where('payment_methods.type', '!=', PaymentMethodType::OldSystem->value)
            ->whereBetween('folio_lines.posting_date', [$filters->from, $filters->to])
            ->groupBy('payments.received_by', 'users.name', 'payment_methods.id', 'payment_methods.name')
            ->selectRaw('COALESCE(payments.received_by, 0) as staff_id, users.name as staff, payment_methods.id as method_id, payment_methods.name as method, COUNT(*) as count')
            ->selectRaw('COALESCE(SUM(payments.amount) FILTER (WHERE payments.refund_of_id IS NULL), 0) as amount_in')
            ->selectRaw('COALESCE(SUM(payments.amount) FILTER (WHERE payments.refund_of_id IS NOT NULL), 0) as amount_out')
            ->orderBy('users.name')
            ->orderBy('payment_methods.name')
            ->get();

        $rows = [];

        foreach ($groups as $group) {
            $key = $group->staff_id.':'.$group->method_id;

            if ($wanted !== null && ! isset($wanted[$key])) {
                continue;
            }

            $in = Money::format((string) $group->amount_in);
            $out = Money::format((string) $group->amount_out);
            $values = [
                'staff' => (string) ($group->staff ?? __('No staff')),
                'method' => (string) $group->method,
                'count' => (int) $group->count,
                'in' => $in,
                'out' => $out,
                'net' => Money::format(BigDecimal::of($in)->minus($out)),
            ];
            $rows[] = new ArrayReportRow($key, array_map(strval(...), $values), $values);
        }

        return $rows;
    }

    /** @param list<ReportRow> $rows */
    public function totals(array $rows): ReportTotals
    {
        $money = static fn (string $key): string => Money::format(array_reduce(
            $rows,
            static fn (BigDecimal $sum, ReportRow $row): BigDecimal => $sum->plus((string) $row->values()[$key]),
            BigDecimal::zero(),
        ));

        return new ReportTotals([
            'staff' => null,
            'method' => null,
            'count' => array_sum(array_map(static fn (ReportRow $row): int => (int) $row->values()['count'], $rows)),
            'in' => $money('in'),
            'out' => $money('out'),
            'net' => $money('net'),
        ]);
    }
}
