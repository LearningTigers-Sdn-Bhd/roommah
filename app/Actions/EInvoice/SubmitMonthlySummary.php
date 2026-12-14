<?php

declare(strict_types=1);

namespace App\Actions\EInvoice;

use App\Data\EInvoice\EInvoiceLine;
use App\Data\EInvoice\EInvoiceTax;
use App\Enums\EInvoice\EInvoiceScope;
use App\Enums\EInvoice\EInvoiceStatus;
use App\Enums\EInvoice\EInvoiceType;
use App\Enums\Folio\FolioStatus;
use App\Exceptions\ActionRefused;
use App\Models\EInvoice\EInvoiceSubmission;
use App\Models\EInvoice\EInvoiceSubmissionFolio;
use App\Models\EInvoice\PropertyEInvoiceSetting;
use App\Models\Folio\Folio;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\EInvoice\DocumentEncoder;
use App\Services\EInvoice\EInvoiceDocumentBuilder;
use App\Services\EInvoice\FolioReportLines;
use App\Services\EInvoice\SupplierDetails;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Builds the general public summary for one month: one line per stay, at most 100 stays a document. Stays over
 * RM 10,000 cannot go in a summary, and are listed for an individual e-invoice instead.
 */
final class SubmitMonthlySummary
{
    public const int MAX_STAYS_PER_DOCUMENT = 100;

    public const string STAY_LIMIT = '10000.00';

    /** Every property is in Malaysia, so the month is read in Malaysia time. */
    private const string TIME_ZONE = 'Asia/Kuala_Lumpur';

    public function __construct(
        private readonly FolioReportLines $reportLines,
        private readonly EInvoiceDocumentBuilder $builder,
        private readonly DocumentEncoder $encoder,
        private readonly SupplierDetails $supplier,
        private readonly SendEInvoiceDocument $send,
    ) {}

    /** @return array{submissions: list<EInvoiceSubmission>, skipped_over_limit: list<string>} */
    public function __invoke(?User $actor, Property $property, CarbonImmutable $month): array
    {
        [$settings, $records, $skipped] = DB::transaction(fn (): array => $this->reserve($actor, $property, $month));

        $submissions = [];
        foreach ($records as $record) {
            $submissions[] = ($this->send)($settings, $record);
        }

        return ['submissions' => $submissions, 'skipped_over_limit' => $skipped];
    }

    /** @return array{PropertyEInvoiceSetting, list<EInvoiceSubmission>, list<string>} */
    private function reserve(?User $actor, Property $property, CarbonImmutable $month): array
    {
        $settings = PropertyEInvoiceSetting::query()->where('property_id', $property->id)->lockForUpdate()->first();
        if ($settings === null || ! $settings->enabled) {
            throw ActionRefused::because(__('E-invoices are off for this property. Switch them on in E-invoice settings.'), 'einvoice_off');
        }
        if ($this->supplier->missing($settings) !== []) {
            throw ActionRefused::because(__('Complete the hotel details before sending a monthly summary.'), 'details_missing');
        }

        $start = $month->setTimezone(self::TIME_ZONE)->startOfMonth();
        $end = $start->endOfMonth();
        $stays = $this->stays($property, $start, $end);

        $included = [];
        $skipped = [];
        foreach ($stays as $folio) {
            $lines = $this->reportLines->for($folio);
            $taxable = BigDecimal::zero();
            $taxes = [];
            foreach ($lines as $line) {
                $taxable = $taxable->plus($line->amount);
                array_push($taxes, ...$line->taxes);
            }
            $total = $taxable->plus(array_reduce($taxes, fn (BigDecimal $sum, EInvoiceTax $tax): BigDecimal => $sum->plus($tax->amount), BigDecimal::zero()));

            if ($total->isLessThanOrEqualTo(0)) {
                continue;
            }
            if ($total->isGreaterThan(self::STAY_LIMIT)) {
                $skipped[] = (string) $folio->invoice_number;

                continue;
            }
            $included[] = ['folio' => $folio, 'taxable' => $taxable, 'taxes' => $taxes];
        }

        $records = [];
        foreach (array_chunk($included, self::MAX_STAYS_PER_DOCUMENT) as $index => $chunk) {
            $records[] = $this->record($actor, $property, $settings, $start, $index + 1, $chunk);
        }

        return [$settings, $records, $skipped];
    }

    /** @return array<int, Folio> */
    private function stays(Property $property, CarbonImmutable $start, CarbonImmutable $end): array
    {
        return Folio::query()->where('property_id', $property->id)->where('status', FolioStatus::Closed->value)
            ->whereNull('payer_company_id')->whereBetween('closed_at', [$start->utc(), $end->utc()])
            ->whereNotNull('invoice_number')
            ->whereNotExists(fn ($query) => $query->from('e_invoice_submissions as own')
                ->whereColumn('own.folio_id', 'folios.id')->where('own.scope', EInvoiceScope::Folio->value)
                ->whereIn('own.status', [EInvoiceStatus::Pending->value, EInvoiceStatus::Submitted->value, EInvoiceStatus::Valid->value]))
            ->whereNotExists(fn ($query) => $query->from('e_invoice_submission_folios as link')
                ->join('e_invoice_submissions as summary', 'summary.id', '=', 'link.e_invoice_submission_id')
                ->whereColumn('link.folio_id', 'folios.id')->where('summary.scope', EInvoiceScope::Monthly->value)
                ->whereIn('summary.status', [EInvoiceStatus::Pending->value, EInvoiceStatus::Submitted->value, EInvoiceStatus::Valid->value]))
            ->orderBy('id')->get()->all();
    }

    /**
     * @param  list<array{folio: Folio, taxable: BigDecimal, taxes: list<EInvoiceTax>}>  $chunk
     */
    private function record(?User $actor, Property $property, PropertyEInvoiceSetting $settings, CarbonImmutable $start, int $position, array $chunk): EInvoiceSubmission
    {
        $period = $start->format('Ym');
        $attempts = EInvoiceSubmission::query()->where('property_id', $property->id)
            ->where('submission_key', 'like', 'monthly:'.$period.':'.$position.':%')->count();
        $number = sprintf('%s-%s-%02d', $property->code, $period, $position).($attempts > 0 ? '-'.($attempts + 1) : '');

        $lines = [];
        foreach ($chunk as $stay) {
            $lines[] = new EInvoiceLine('Stay '.$stay['folio']->invoice_number, $stay['taxable'], $stay['taxes']);
        }

        $built = $this->builder->build($number, EInvoiceType::Invoice, now(), $this->supplier->from($settings), $this->generalPublic(), $lines);
        $record = EInvoiceSubmission::query()->create([
            'property_id' => $property->id,
            'scope' => EInvoiceScope::Monthly,
            'type' => EInvoiceType::Invoice,
            'status' => EInvoiceStatus::Pending,
            'submission_key' => 'monthly:'.$period.':'.$position.':'.($attempts + 1),
            'document_number' => $number,
            'created_by' => $actor?->id,
            'document_hash' => $this->encoder->encode($built['payload'], $number)['documentHash'],
            'total_amount' => (string) $built['total'],
            'tax_amount' => (string) $built['tax'],
            'currency' => 'MYR',
            'document_snapshot' => $built['payload'],
            'buyer_snapshot' => $this->generalPublic(),
            'sent_at' => now(),
        ]);

        foreach ($chunk as $index => $stay) {
            EInvoiceSubmissionFolio::query()->create([
                'property_id' => $property->id,
                'e_invoice_submission_id' => $record->id,
                'folio_id' => $stay['folio']->id,
                'line_number' => $index + 1,
            ]);
        }

        return $record;
    }

    /** The general public buyer LHDN takes for consolidated sales, with TIN EI00000000010 and classification 004. */
    /** @return array<string, string> */
    private function generalPublic(): array
    {
        return [
            'name' => 'General Public',
            'tin' => 'EI00000000010',
            'brn' => 'NA',
            'msic' => '004',
            'industry' => '',
            'email' => '',
            'phone' => '',
            'address' => 'NA',
            'city' => 'NA',
            'postcode' => '00000',
            'state' => '17',
        ];
    }
}
