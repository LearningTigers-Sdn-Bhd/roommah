<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Data\Reports\ArrayReportRow;
use App\Data\Reports\ReportColumn;
use App\Data\Reports\ReportFilters;
use App\Data\Reports\ReportRow;
use App\Data\Reports\ReportTotals;
use App\Enums\Reports\ColumnAlign;
use App\Enums\Reports\PageOrientation;
use App\Enums\Reports\ReportCategory;
use App\Enums\Reports\ReportKey;
use App\Models\Catalogues\TransactionCode;
use App\Models\Folio\FolioLine;
use App\Models\Property\Property;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Builder;

/**
 * Every folio line of the property posted in the range, of any kind, by posting date, optionally for one transaction
 * code. Amounts are signed as in the ledger: payments and reversals are negative. Guest or payer follows the Folio
 * ledger: the payer company, else the payer guest, else the booker.
 */
final class FolioLedgerReport extends AbstractReport implements HasTotals
{
    public function key(): ReportKey
    {
        return ReportKey::FolioLedger;
    }

    public function label(): string
    {
        return __('Folio ledger');
    }

    public function category(): ReportCategory
    {
        return ReportCategory::Finance;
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
            new ReportColumn('date', __('Posting date'), ColumnAlign::Left),
            new ReportColumn('service_date', __('Service date'), ColumnAlign::Left, defaultVisible: false),
            new ReportColumn('folio', __('Folio'), ColumnAlign::Left),
            new ReportColumn('reservation', __('Reservation'), ColumnAlign::Left),
            new ReportColumn('guest', __('Guest / payer'), ColumnAlign::Left),
            new ReportColumn('code', __('Code'), ColumnAlign::Left),
            new ReportColumn('description', __('Description'), ColumnAlign::Left),
            new ReportColumn('kind', __('Kind'), ColumnAlign::Left),
            new ReportColumn('staff', __('Staff'), ColumnAlign::Left),
            new ReportColumn('amount', __('Amount'), ColumnAlign::Right, money: true),
        ];
    }

    /**
     * @param  list<int|string>|null  $rowKeys
     * @return list<ReportRow>
     */
    public function rows(Property $property, ReportFilters $filters, ?array $rowKeys = null): array
    {
        return array_values($this->query($property, $filters)
            ->when($rowKeys !== null, static fn (Builder $query) => $query->whereIn('folio_lines.id', $rowKeys))
            ->orderBy('folio_lines.posting_date')
            ->orderBy('folio_lines.id')
            ->get()
            ->map(static function (FolioLine $line): ArrayReportRow {
                $folio = $line->folio;
                $guest = $folio->payerCompany->name ?? $folio->payerGuest->full_name ?? $folio->reservation->booker->full_name;

                return new ArrayReportRow($line->id, [
                    'date' => $line->posting_date->format('j M Y'),
                    'service_date' => $line->service_date->format('j M Y'),
                    'folio' => $folio->number,
                    'reservation' => $folio->reservation->reference,
                    'guest' => (string) $guest,
                    'code' => $line->transactionCode->code,
                    'description' => $line->description,
                    'kind' => $line->kind->label(),
                    'staff' => (string) ($line->user->name ?? ''),
                    'amount' => Money::display($line->amount),
                ], [
                    'date' => $line->posting_date->toDateString(),
                    'service_date' => $line->service_date->toDateString(),
                    'folio' => $folio->number,
                    'reservation' => $folio->reservation->reference,
                    'guest' => (string) $guest,
                    'code' => $line->transactionCode->code,
                    'description' => $line->description,
                    'kind' => $line->kind->label(),
                    'staff' => (string) ($line->user->name ?? ''),
                    'amount' => (float) $line->amount,
                ]);
            })
            ->all());
    }

    /**
     * The transaction codes of the property for the code filter, by code.
     *
     * @return list<array{value: string, label: string}>
     */
    public function codeOptions(Property $property): array
    {
        return array_values(TransactionCode::query()
            ->where('property_id', $property->id)
            ->orderBy('code')
            ->get(['code', 'name'])
            ->map(static fn (TransactionCode $code): array => ['value' => $code->code, 'label' => "{$code->code} · {$code->name}"])
            ->all());
    }

    /**
     * @param  list<ReportRow>  $rows
     */
    public function totals(array $rows): ReportTotals
    {
        $amount = BigDecimal::zero();

        foreach ($rows as $row) {
            $amount = $amount->plus((string) $row->values()['amount']);
        }

        return new ReportTotals([
            'date' => null,
            'service_date' => null,
            'folio' => null,
            'reservation' => null,
            'guest' => null,
            'code' => null,
            'description' => null,
            'kind' => null,
            'staff' => null,
            'amount' => Money::format($amount),
        ]);
    }

    /**
     * @return Builder<FolioLine>
     */
    private function query(Property $property, ReportFilters $filters): Builder
    {
        return FolioLine::query()
            ->join('folios', 'folios.id', '=', 'folio_lines.folio_id')
            ->where('folios.property_id', $property->id)
            ->where('folio_lines.property_id', $property->id)
            ->whereBetween('folio_lines.posting_date', [$filters->from, $filters->to])
            ->select('folio_lines.*')
            ->with(['folio.reservation.booker', 'folio.payerGuest', 'folio.payerCompany', 'transactionCode', 'user']);
    }
}
