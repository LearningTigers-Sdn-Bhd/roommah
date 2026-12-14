<?php

declare(strict_types=1);

namespace App\Services\EInvoice;

use App\Data\EInvoice\EInvoiceLine;
use App\Data\EInvoice\EInvoiceTax;
use App\Enums\EInvoice\EInvoiceType;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/**
 * Builds the version 1.0 UBL invoice JSON LHDN takes. Totals are exact; numbers are written to the sen.
 */
final class EInvoiceDocumentBuilder
{
    private const array NAMESPACES = [
        '_D' => 'urn:oasis:names:specification:ubl:schema:xsd:Invoice-2',
        '_A' => 'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2',
        '_B' => 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2',
    ];

    /**
     * @param  array<string, string>  $supplier
     * @param  array<string, string>  $buyer
     * @param  list<EInvoiceLine>  $lines
     * @param  array{uuid: string, code_number: string}|null  $original  Required for credit and refund notes.
     * @return array{payload: array<string, mixed>, total: BigDecimal, tax: BigDecimal}
     */
    public function build(
        string $number,
        EInvoiceType $type,
        CarbonImmutable $issuedAt,
        array $supplier,
        array $buyer,
        array $lines,
        ?array $original = null,
    ): array {
        $issuedUtc = $issuedAt->utc();
        $taxable = BigDecimal::zero();
        $tax = BigDecimal::zero();
        $lineBlocks = [];
        $taxes = [];

        foreach ($lines as $index => $line) {
            $taxable = $taxable->plus($line->amount);
            $tax = $tax->plus($line->tax());
            $lineBlocks[] = $this->line($index + 1, $line);
            array_push($taxes, ...$line->taxes);
        }

        $body = [
            'ID' => [['_' => $number]],
            'IssueDate' => [['_' => $issuedUtc->format('Y-m-d')]],
            'IssueTime' => [['_' => $issuedUtc->format('H:i:s').'Z']],
            'InvoiceTypeCode' => [['_' => $type->value, 'listVersionID' => '1.0']],
            'DocumentCurrencyCode' => [['_' => 'MYR']],
            'TaxCurrencyCode' => [['_' => 'MYR']],
            'AccountingSupplierParty' => [['Party' => [$this->party($supplier)]]],
            'AccountingCustomerParty' => [['Party' => [$this->party($buyer)]]],
            'InvoiceLine' => $lineBlocks,
            'TaxTotal' => [['TaxAmount' => [$this->amount($tax)], 'TaxSubtotal' => $this->taxSubtotals($taxes)]],
            'LegalMonetaryTotal' => [$this->monetaryTotal($taxable, $tax)],
        ];

        if ($original !== null) {
            $body['BillingReference'] = [['InvoiceDocumentReference' => [[
                'UUID' => [['_' => $original['uuid']]],
                'ID' => [['_' => $original['code_number']]],
            ]]]];
        }

        return [
            'payload' => [...self::NAMESPACES, 'Invoice' => [$body]],
            'total' => $taxable->plus($tax)->toScale(2, RoundingMode::HalfUp),
            'tax' => $tax->toScale(2, RoundingMode::HalfUp),
        ];
    }

    /** @return array<string, mixed> */
    private function line(int $id, EInvoiceLine $line): array
    {
        return [
            'ID' => [['_' => (string) $id]],
            'InvoicedQuantity' => [['_' => 1, 'unitCode' => 'C62']],
            'LineExtensionAmount' => [$this->amount($line->amount)],
            'Item' => [['Description' => [['_' => $line->description]]]],
            'Price' => [['PriceAmount' => [$this->amount($line->amount)]]],
            'TaxTotal' => [['TaxAmount' => [$this->amount($line->tax())], 'TaxSubtotal' => $this->taxSubtotals($line->taxes)]],
        ];
    }

    /**
     * One subtotal per LHDN type and rate. Equal types and rates add up.
     *
     * @param  list<EInvoiceTax>  $taxes
     * @return list<array<string, mixed>>
     */
    private function taxSubtotals(array $taxes): array
    {
        $groups = [];
        foreach ($taxes as $tax) {
            $key = $tax->typeCode.'|'.($tax->percent?->toScale(2, RoundingMode::HalfUp)->__toString() ?? '');
            $groups[$key] ??= ['tax' => $tax, 'taxable' => BigDecimal::zero(), 'amount' => BigDecimal::zero()];
            $groups[$key]['taxable'] = $groups[$key]['taxable']->plus($tax->taxable);
            $groups[$key]['amount'] = $groups[$key]['amount']->plus($tax->amount);
        }

        $blocks = [];
        foreach ($groups as $group) {
            $category = [
                'ID' => [['_' => $group['tax']->typeCode]],
                'TaxScheme' => [['ID' => [['_' => 'OTH', 'schemeID' => 'UN/ECE 5153', 'schemeAgencyID' => '6']]]],
            ];
            if ($group['tax']->percent !== null) {
                $category['Percent'] = [['_' => $this->number($group['tax']->percent)]];
            }
            $blocks[] = [
                'TaxableAmount' => [$this->amount($group['taxable'])],
                'TaxAmount' => [$this->amount($group['amount'])],
                'TaxCategory' => [$category],
            ];
        }

        return $blocks;
    }

    /** @return array<string, mixed> */
    private function monetaryTotal(BigDecimal $taxable, BigDecimal $tax): array
    {
        return [
            'LineExtensionAmount' => [$this->amount($taxable)],
            'TaxExclusiveAmount' => [$this->amount($taxable)],
            'TaxInclusiveAmount' => [$this->amount($taxable->plus($tax))],
            'PayableAmount' => [$this->amount($taxable->plus($tax))],
        ];
    }

    /**
     * @param  array<string, string>  $details
     * @return array<string, mixed>
     */
    private function party(array $details): array
    {
        return [
            'IndustryClassificationCode' => [['_' => $details['msic'], 'name' => $details['industry']]],
            'PostalAddress' => [[
                'CityName' => [['_' => $details['city']]],
                'PostalZone' => [['_' => $details['postcode']]],
                'CountrySubentityCode' => [['_' => $details['state']]],
                'AddressLine' => [['Line' => [['_' => $details['address']]]]],
                'Country' => [['IdentificationCode' => [['_' => 'MYS', 'listID' => 'ISO3166-1', 'listAgencyID' => '6']]]],
            ]],
            'PartyLegalEntity' => [['RegistrationName' => [['_' => $details['name']]]]],
            'PartyIdentification' => [
                ['ID' => [['_' => $details['tin'], 'schemeID' => 'TIN']]],
                ['ID' => [['_' => $details['brn'], 'schemeID' => 'BRN']]],
            ],
            'Contact' => [['Telephone' => [['_' => $details['phone']]], 'ElectronicMail' => [['_' => $details['email']]]]],
        ];
    }

    /** @return array{_: float, currencyID: string} */
    private function amount(BigDecimal $value): array
    {
        return ['_' => $this->number($value), 'currencyID' => 'MYR'];
    }

    /** Written as a JSON number, rounded half up to the sen. The exact value is kept in the database. */
    private function number(BigDecimal $value): float
    {
        return (float) $value->toScale(2, RoundingMode::HalfUp)->__toString();
    }
}
