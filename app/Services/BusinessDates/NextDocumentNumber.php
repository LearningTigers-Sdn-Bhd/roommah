<?php

declare(strict_types=1);

namespace App\Services\BusinessDates;

use App\Actions\BusinessDates\GenerateDocumentPrefix;
use App\Enums\BusinessDates\DocumentType;
use App\Models\BusinessDates\DocumentSequence;
use App\Models\Property\Property;
use Illuminate\Support\Facades\DB;

/**
 * Issues the next sequential document number for a property, document type, and
 * business-date year under a row lock so concurrent callers never collide.
 */
final class NextDocumentNumber
{
    public function __construct(
        private CurrentBusinessDate $currentBusinessDate,
        private PropertyToday $propertyToday,
        private DocumentReference $documentReference,
        private GenerateDocumentPrefix $generateDocumentPrefix,
    ) {}

    public function __invoke(Property $property, DocumentType $type): IssuedDocumentNumber
    {
        $year = ($this->currentBusinessDate->date($property) ?? $this->propertyToday->date($property))->year;
        $prefix = ($this->generateDocumentPrefix)($property);

        $number = DB::transaction(function () use ($property, $type, $year): int {
            DocumentSequence::query()->insertOrIgnore([
                'property_id' => $property->id,
                'type' => $type->value,
                'year' => $year,
                'last_number' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $sequence = DocumentSequence::query()
                ->where('property_id', $property->id)
                ->where('type', $type->value)
                ->where('year', $year)
                ->lockForUpdate()
                ->firstOrFail();

            $sequence->last_number++;
            $sequence->save();

            return $sequence->last_number;
        });

        return new IssuedDocumentNumber(
            number: $number,
            year: $year,
            reference: $this->documentReference->format($prefix, $year, $type, $number),
        );
    }
}
