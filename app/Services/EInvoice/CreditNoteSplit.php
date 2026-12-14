<?php

declare(strict_types=1);

namespace App\Services\EInvoice;

use App\Data\EInvoice\EInvoiceLine;
use App\Data\EInvoice\EInvoiceTax;
use App\Enums\EInvoice\EInvoiceScope;
use App\Enums\EInvoice\EInvoiceStatus;
use App\Enums\EInvoice\LhdnTaxType;
use App\Models\EInvoice\EInvoiceSubmission;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * How a credit or refund note takes its amount off an e-invoice, read from what LHDN received for the e-invoice and
 * its live notes. What is left falls in three parts:
 *
 * - SST, by rate: the charges Service Tax is on, and that tax. A part credit takes SST off in proportion, so the note
 *   shows the rate and the SST it adjusts (Service Tax Act 2018, section 23).
 * - Untaxed: the charges with no Service Tax.
 * - Levies: tourism tax and other fixed levies. They are charged per room-night, not on the price, so a part credit
 *   leaves them. They come off only with the whole remaining amount.
 *
 * Amounts are tax included, as staff enter them. Ported from estatell's CreditNoteSplit with the same rounding.
 *
 * @phpstan-type Parts array{sst: array<string, array{net: BigDecimal, tax: BigDecimal, percent: BigDecimal}>, untaxed: BigDecimal, levies: array<string, BigDecimal>}
 */
final class CreditNoteSplit
{
    /** @return Parts */
    public function remaining(EInvoiceSubmission $original): array
    {
        $left = $this->parts($original->document_snapshot);

        $notes = EInvoiceSubmission::query()->where('property_id', $original->property_id)
            ->where('original_submission_id', $original->id)->where('scope', EInvoiceScope::CreditNote->value)
            ->whereIn('status', [EInvoiceStatus::Pending->value, EInvoiceStatus::Submitted->value, EInvoiceStatus::Valid->value])
            ->get(['id', 'document_snapshot']);

        foreach ($notes as $note) {
            $taken = $this->parts($note->document_snapshot);
            foreach ($taken['sst'] as $rate => $part) {
                $left['sst'][$rate] ??= ['net' => BigDecimal::zero(), 'tax' => BigDecimal::zero(), 'percent' => $part['percent']];
                $left['sst'][$rate]['net'] = $left['sst'][$rate]['net']->minus($part['net']);
                $left['sst'][$rate]['tax'] = $left['sst'][$rate]['tax']->minus($part['tax']);
            }
            $left['untaxed'] = $left['untaxed']->minus($taken['untaxed']);
            foreach ($taken['levies'] as $type => $amount) {
                $left['levies'][$type] = ($left['levies'][$type] ?? BigDecimal::zero())->minus($amount);
            }
        }
        $left['levies'] = array_filter($left['levies'], fn (BigDecimal $amount): bool => $amount->isPositive());

        return $left;
    }

    /**
     * What a part credit may take off: everything left but the levies.
     *
     * @param  Parts  $remaining
     */
    public function creditable(array $remaining): BigDecimal
    {
        $sum = $remaining['untaxed'];
        foreach ($remaining['sst'] as $part) {
            $sum = $sum->plus($part['net'])->plus($part['tax']);
        }

        return $sum->toScale(2);
    }

    /** @param  Parts  $remaining */
    public function levies(array $remaining): BigDecimal
    {
        return array_reduce($remaining['levies'], fn (BigDecimal $sum, BigDecimal $amount): BigDecimal => $sum->plus($amount), BigDecimal::zero())->toScale(2);
    }

    /**
     * The note's lines for `$credit` (tax included): one per SST rate with its rate and tax, one for untaxed charges,
     * and the levies on the first line when the whole remaining amount is credited. Null when the credit is more than
     * a part credit may take and not the whole remaining amount.
     *
     * @param  Parts  $remaining
     * @return list<EInvoiceLine>|null
     */
    public function lines(array $remaining, BigDecimal $credit, string $description): ?array
    {
        $credit = $credit->toScale(2, RoundingMode::HalfUp);
        $creditable = $this->creditable($remaining);
        $levies = $this->levies($remaining);

        $split = match (true) {
            $levies->isPositive() && $credit->isEqualTo($creditable->plus($levies)) => $remaining,
            $credit->isEqualTo($creditable) => [...$remaining, 'levies' => []],
            ! $credit->isPositive() || $credit->isGreaterThan($creditable) => null,
            default => $this->proportional($remaining, $credit, $creditable),
        };

        return $split === null ? null : $this->toLines($split, $description);
    }

    /**
     * Each part takes its share of the credit; within an SST part the tax takes its share of that part. The last part
     * takes what rounding left, so the parts add up to the credit to the sen.
     *
     * @param  Parts  $remaining
     * @return Parts
     */
    private function proportional(array $remaining, BigDecimal $credit, BigDecimal $creditable): array
    {
        $parts = [];
        foreach ($remaining['sst'] as $rate => $part) {
            $parts[] = ['rate' => (string) $rate, 'gross' => $part['net']->plus($part['tax'])];
        }
        $parts[] = ['rate' => null, 'gross' => $remaining['untaxed']];
        $parts = array_values(array_filter($parts, fn (array $part): bool => $part['gross']->isPositive()));

        $split = ['sst' => [], 'untaxed' => BigDecimal::zero(), 'levies' => []];
        $given = BigDecimal::zero();
        foreach ($parts as $index => $part) {
            $share = $index === count($parts) - 1
                ? $credit->minus($given)
                : $credit->multipliedBy($part['gross'])->dividedBy($creditable, 2, RoundingMode::HalfUp);
            $given = $given->plus($share);

            if ($part['rate'] === null) {
                $split['untaxed'] = $share;

                continue;
            }
            $sst = $remaining['sst'][$part['rate']];
            $tax = $share->multipliedBy($sst['tax'])->dividedBy($part['gross'], 2, RoundingMode::HalfUp);
            $split['sst'][$part['rate']] = ['net' => $share->minus($tax), 'tax' => $tax, 'percent' => $sst['percent']];
        }

        return $split;
    }

    /**
     * @param  Parts  $split
     * @return list<EInvoiceLine>
     */
    private function toLines(array $split, string $description): array
    {
        $parts = [];
        foreach ($split['sst'] as $part) {
            if ($part['net']->isPositive() || $part['tax']->isPositive()) {
                $parts[] = ['net' => $part['net'], 'taxes' => [new EInvoiceTax(LhdnTaxType::ServiceTax->value, $part['percent'], $part['net'], $part['tax'])]];
            }
        }
        if ($split['untaxed']->isPositive() || $parts === []) {
            $parts[] = ['net' => $split['untaxed'], 'taxes' => []];
        }
        foreach ($split['levies'] as $type => $amount) {
            $parts[0]['taxes'][] = new EInvoiceTax((string) $type, null, $parts[0]['net'], $amount);
        }

        return array_map(fn (array $part): EInvoiceLine => new EInvoiceLine($description, $part['net'], $part['taxes']), $parts);
    }

    /**
     * The parts of one stored document, by its lines. A line's Service Tax is on the charges its subtotal names, the
     * rest of the line is untaxed, and every other tax is a levy.
     *
     * @param  array<string, mixed>|null  $payload
     * @return Parts
     */
    private function parts(?array $payload): array
    {
        $parts = ['sst' => [], 'untaxed' => BigDecimal::zero(), 'levies' => []];

        foreach ((array) data_get($payload, 'Invoice.0.InvoiceLine', []) as $line) {
            $net = $this->amount(data_get($line, 'LineExtensionAmount.0._'));
            $sstTaxable = BigDecimal::zero();

            foreach ((array) data_get($line, 'TaxTotal.0.TaxSubtotal', []) as $subtotal) {
                $type = (string) data_get($subtotal, 'TaxCategory.0.ID.0._');
                $taxable = $this->amount(data_get($subtotal, 'TaxableAmount.0._'));
                $tax = $this->amount(data_get($subtotal, 'TaxAmount.0._'));

                if ($type === LhdnTaxType::ServiceTax->value) {
                    $percent = data_get($subtotal, 'TaxCategory.0.Percent.0._') !== null
                        ? $this->amount(data_get($subtotal, 'TaxCategory.0.Percent.0._'))
                        : ($taxable->isZero() ? BigDecimal::zero() : $tax->multipliedBy(100)->dividedBy($taxable, 0, RoundingMode::HalfUp)->toScale(2));
                    $key = (string) $percent;
                    $parts['sst'][$key] ??= ['net' => BigDecimal::zero(), 'tax' => BigDecimal::zero(), 'percent' => $percent];
                    $parts['sst'][$key]['net'] = $parts['sst'][$key]['net']->plus($taxable);
                    $parts['sst'][$key]['tax'] = $parts['sst'][$key]['tax']->plus($tax);
                    $sstTaxable = $sstTaxable->plus($taxable);
                } elseif ($tax->isPositive()) {
                    $parts['levies'][$type] = ($parts['levies'][$type] ?? BigDecimal::zero())->plus($tax);
                }
            }

            if ($net->isGreaterThan($sstTaxable)) {
                $parts['untaxed'] = $parts['untaxed']->plus($net->minus($sstTaxable));
            }
        }

        return $parts;
    }

    private function amount(mixed $value): BigDecimal
    {
        return BigDecimal::of((string) ($value ?? 0))->toScale(2, RoundingMode::HalfUp);
    }
}
