<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Data\Reports\ArrayReportRow;
use App\Data\Reports\ReportColumn;
use App\Data\Reports\ReportFilters;
use App\Data\Reports\ReportRow;
use App\Data\Reports\ReportTotals;
use App\Enums\Catalogues\SystemTransactionCode as Code;
use App\Enums\Catalogues\TransactionCategory;
use App\Enums\Catalogues\TransactionKind;
use App\Enums\Reports\ColumnAlign;
use App\Enums\Reports\PageOrientation;
use App\Enums\Reports\ReportCategory;
use App\Enums\Reports\ReportKey;
use App\Models\Catalogues\Tax;
use App\Models\Folio\FolioLine;
use App\Models\Property\Property;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Daily report › Charges: the charge register, Revenue at guest level. A row is an owner line and a posting date: a
 * charge, a later discount or a reversal, with its inline discount and its taxes. For the same dates the totals equal
 * the Daily revenue buckets. The owner of a line is worked out by `ChargeOwnerResolver`.
 */
final class DailyChargesReport extends AbstractReport implements HasTotals
{
    public function __construct(private RevenueLedger $ledger) {}

    public function key(): ReportKey
    {
        return ReportKey::DailyCharges;
    }

    public function label(): string
    {
        return __('Daily charges');
    }

    public function category(): ReportCategory
    {
        return ReportCategory::Revenue;
    }

    public function defaultOrientation(): PageOrientation
    {
        return PageOrientation::Landscape;
    }

    public function maxRangeDays(): int
    {
        return 31;
    }

    public function defaultSort(): string
    {
        return 'date';
    }

    /**
     * @return list<ReportColumn>
     */
    public function columns(Property $property): array
    {
        return [
            new ReportColumn('date', __('Date'), ColumnAlign::Left),
            new ReportColumn('charge', __('Charge'), ColumnAlign::Left),
            new ReportColumn('booking', __('Booking'), ColumnAlign::Left),
            new ReportColumn('guest', __('Guest / payer'), ColumnAlign::Left),
            new ReportColumn('base', __('Base'), ColumnAlign::Right, money: true),
            new ReportColumn('discount', __('Discount'), ColumnAlign::Right, money: true),
            new ReportColumn('bucket', __('Bucket'), ColumnAlign::Left, defaultVisible: false),
            new ReportColumn('folio', __('Folio'), ColumnAlign::Left, defaultVisible: false),
            new ReportColumn('code', __('Code'), ColumnAlign::Left, defaultVisible: false),
            new ReportColumn('status', __('Status'), ColumnAlign::Left, defaultVisible: false),
            new ReportColumn('staff', __('Staff'), ColumnAlign::Left, defaultVisible: false),
        ];
    }

    /**
     * @param  list<int|string>|null  $rowKeys
     * @return list<ReportRow>
     */
    public function rows(Property $property, ReportFilters $filters, ?array $rowKeys = null): array
    {
        $lines = $this->lines($property, $filters);
        $resolver = new ChargeOwnerResolver($lines);
        $taxes = Tax::query()->where('property_id', $property->id)->get(['code', 'transaction_code_id'])->keyBy('transaction_code_id');
        $groups = [];

        foreach ($lines as $line) {
            $owner = $resolver->ownerOf($line);
            $date = $line->posting_date->toDateString();

            if ($line->posting_date->toDateString() < $filters->from || $date > $filters->to) {
                continue;
            }

            if ($owner->posting_date->toDateString() < $filters->from || $owner->posting_date->toDateString() > $filters->to) {
                continue;
            }

            $key = $owner->id.':'.$date;
            $groups[$key] ??= ['owner' => $owner, 'date' => $date, 'discount' => BigDecimal::zero(), 'taxes' => [], 'total' => BigDecimal::zero(), 'lines' => []];
            $groups[$key]['lines'][] = $line;
        }

        if ($rowKeys !== null) {
            $groups = array_intersect_key($groups, array_flip(array_map('strval', $rowKeys)));
        }

        $rows = [];

        foreach ($groups as $key => $group) {
            /** @var FolioLine $owner */
            $owner = $group['owner'];
            $date = $group['date'];
            $base = $owner->posting_date->toDateString() === $date ? BigDecimal::of($owner->amount) : BigDecimal::zero();
            $discount = BigDecimal::zero();
            $taxTotals = [];
            $total = $base;

            foreach ($group['lines'] as $line) {
                if ($line->id === $owner->id) {
                    continue;
                }

                if ($line->kind === TransactionKind::Tax) {
                    $tax = $taxes->get($line->transaction_code_id);

                    if ($tax !== null) {
                        $taxTotals[$tax->code] = ($taxTotals[$tax->code] ?? BigDecimal::zero())->plus($line->amount);
                        $total = $total->plus($line->amount);
                    }

                    continue;
                }

                if ($line->kind === TransactionKind::Adjustment) {
                    $discount = $discount->plus($line->amount);
                    $total = $total->plus($line->amount);
                }
            }

            $folio = $owner->folio;
            $guest = $folio->payerCompany->name ?? $folio->payerGuest->full_name ?? $folio->reservation->booker->full_name;
            $status = $owner->transfer_group_id !== null
                ? __('Moved')
                : ($owner->reversal_of_id !== null ? __('Reversal') : __('Posted'));
            $cells = [
                'date' => CarbonImmutable::parse($date)->format('j M Y'),
                'charge' => $owner->description,
                'booking' => $folio->reservation->reference,
                'guest' => (string) $guest,
                'base' => Money::display(Money::format($base)),
                'discount' => Money::display(Money::format($discount)),
                'bucket' => $this->bucketOf($owner),
                'folio' => $folio->number,
                'code' => $owner->transactionCode->code,
                'status' => $status,
                'staff' => (string) ($owner->user->name ?? ''),
            ];
            $values = [
                'date' => $date,
                'charge' => $owner->description,
                'booking' => $folio->reservation->reference,
                'guest' => (string) $guest,
                'base' => (float) Money::format($base),
                'discount' => (float) Money::format($discount),
                'bucket' => $this->bucketOf($owner),
                'folio' => $folio->number,
                'code' => $owner->transactionCode->code,
                'status' => $status,
                'staff' => (string) ($owner->user->name ?? ''),
            ];

            foreach ($taxes as $tax) {
                $amount = Money::format($taxTotals[$tax->code] ?? BigDecimal::zero());
                $cells['tax:'.$tax->code] = Money::display($amount);
                $values['tax:'.$tax->code] = (float) $amount;
            }

            /** @var array<string, int|float|string> $values */
            $cells['total'] = Money::display(Money::format($total));
            $values['total'] = (float) Money::format($total);
            $rows[] = new ArrayReportRow($key, $cells, $values);
        }

        usort($rows, static fn (ReportRow $a, ReportRow $b): int => [$a->values()['date'], $a->key] <=> [$b->values()['date'], $b->key]);

        return $rows;
    }

    /**
     * @param  list<ReportRow>  $rows
     */
    public function totals(array $rows): ReportTotals
    {
        $figures = [];

        foreach ($rows as $row) {
            foreach ($row->values() as $key => $value) {
                if (in_array($key, ['date', 'charge', 'booking', 'guest', 'bucket', 'folio', 'code', 'status', 'staff'], true)) {
                    $figures[$key] ??= null;

                    continue;
                }

                $figures[$key] = ($figures[$key] ?? BigDecimal::zero())->plus((string) $value);
            }
        }

        return new ReportTotals(array_map(
            static fn ($value) => $value instanceof BigDecimal ? Money::format($value) : $value,
            $figures,
        ));
    }

    /**
     * The lines of the range and every line they point at, so the owner walk never needs a query.
     *
     * @return Collection<int, FolioLine>
     */
    private function lines(Property $property, ReportFilters $filters): Collection
    {
        $lines = $this->ledger->lines($property, CarbonImmutable::parse($filters->from), CarbonImmutable::parse($filters->to))
            ->where('folio_lines.kind', '!=', TransactionKind::Payment->value)
            ->select('folio_lines.*')
            ->with(['folio.reservation.booker', 'folio.payerGuest', 'folio.payerCompany', 'transactionCode'])
            ->orderBy('folio_lines.posting_date')
            ->orderBy('folio_lines.id')
            ->get();
        $referenced = ChargeOwnerResolver::referencedIds($lines);

        if ($referenced !== []) {
            $extra = FolioLine::query()
                ->where('folio_lines.property_id', $property->id)
                ->whereIn('folio_lines.id', $referenced)
                ->with(['folio.reservation.booker', 'folio.payerGuest', 'folio.payerCompany', 'transactionCode'])
                ->get();

            $lines = $lines->merge($extra)->unique('id')->values();
        }

        return $lines;
    }

    /**
     * The bucket of a charge line, for the hidden Bucket column.
     */
    private function bucketOf(FolioLine $line): string
    {
        return match (true) {
            $line->kind === TransactionKind::Adjustment => (string) __('Adjustments'),
            $line->transactionCode->system_key === Code::DayUseRevenue->value => (string) __('Day use'),
            $line->transactionCode->category === TransactionCategory::Room => (string) __('Accommodation'),
            $line->transactionCode->category === TransactionCategory::Fee => (string) __('Fees'),
            default => (string) __('Extras'),
        };
    }
}
