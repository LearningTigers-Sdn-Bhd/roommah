<?php

declare(strict_types=1);

namespace App\Services\CityLedger;

use App\Enums\Catalogues\SystemTransactionCode;
use App\Enums\Catalogues\TransactionKind;
use App\Models\Companies\Company;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\Property\Property;

/**
 * What an issued city ledger document prints: the property, who it bills and the folio lines. Taken once, so a
 * later change to the company or the folio never changes a document already sent. Reads only.
 */
final class ArDocumentSnapshot
{
    /**
     * @return array{property_name: string, property_address: string, company: array<string, mixed>, lines: list<array{description: string, amount: string}>, paid: list<array{date: string, description: string, amount: string}>}
     */
    public function take(Property $property, Company $company, ?Folio $folio = null): array
    {
        $lines = [];
        $paid = [];

        foreach ($folio === null ? [] : $this->standingLines($folio) as $line) {
            if ($line->kind !== TransactionKind::Payment) {
                $lines[] = ['description' => $line->description, 'amount' => (string) $line->amount];
            } elseif ($line->transactionCode->system_key !== SystemTransactionCode::DirectBillPayment->value) {
                $paid[] = ['date' => $line->service_date->toDateString(), 'description' => $line->description, 'amount' => (string) $line->amount];
            }
        }

        return [
            'property_name' => (string) ($property->legal_name ?: $property->name),
            'property_address' => $this->join([
                $property->address_line1,
                $property->address_line2,
                trim($property->postal_code.' '.$property->city),
                $property->state_code,
                $property->country_code,
            ]),
            'company' => [
                'name' => $company->name,
                'brn' => $company->brn,
                'tin' => $company->tin,
                'sst' => $company->sst_registration_number,
                'lines' => array_values(array_filter([
                    $company->billing_address_line1,
                    $company->billing_address_line2,
                    trim($company->billing_postal_code.' '.$company->billing_city),
                    $company->billing_state_code,
                ], static fn (?string $part): bool => trim((string) $part) !== '')),
                'country' => $company->billing_country_code,
            ],
            'lines' => $lines,
            'paid' => $paid,
        ];
    }

    /**
     * The folio's lines that were not reversed: a line and its reversal are both left out.
     *
     * @return iterable<int, FolioLine>
     */
    private function standingLines(Folio $folio): iterable
    {
        return FolioLine::query()
            ->where('property_id', $folio->property_id)
            ->where('folio_id', $folio->id)
            ->whereNull('reversal_of_id')
            ->whereDoesntHave('reversal')
            ->with('transactionCode:id,system_key')
            ->orderBy('service_date')
            ->orderBy('id')
            ->get();
    }

    /**
     * @param  list<string|null>  $parts
     */
    private function join(array $parts): string
    {
        return implode(', ', array_filter($parts, static fn (?string $part): bool => trim((string) $part) !== ''));
    }
}
