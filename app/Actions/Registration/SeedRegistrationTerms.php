<?php

declare(strict_types=1);

namespace App\Actions\Registration;

use App\Enums\Property\Locale;
use App\Enums\Property\PropertyType;
use App\Enums\Registration\TermsDocumentKind;
use App\Enums\Registration\TermsPreset;
use App\Models\Property\Property;
use App\Models\Registration\TermsDocument;
use Illuminate\Support\Facades\DB;

final class SeedRegistrationTerms
{
    public function __construct(
        private ApplyTermsPreset $applyTermsPreset,
    ) {}

    /**
     * Seed the default "Standard" terms document in every supported language if missing.
     */
    public function __invoke(Property $property, ?PropertyType $type = null): void
    {
        $type ??= $property->type ?? PropertyType::Hotel;
        $preset = TermsPreset::forPropertyType($type);

        DB::transaction(function () use ($property, $preset): void {
            $property = Property::query()->lockForUpdate()->findOrFail($property->id);

            $exists = TermsDocument::query()
                ->where('property_id', $property->id)
                ->ofKind(TermsDocumentKind::RegistrationTerms)
                ->where('is_default', true)
                ->exists();

            if ($exists) {
                return;
            }

            $document = new TermsDocument([
                'kind' => TermsDocumentKind::RegistrationTerms,
                'name' => 'Standard',
                'is_default' => true,
            ]);
            $document->property_id = $property->id;
            $document->save();

            $locales = strtoupper((string) $property->country_code) === 'MY'
                ? Locale::cases()
                : [Locale::English];

            foreach ($locales as $locale) {
                ($this->applyTermsPreset)($document, $locale, null, $preset);
            }
        });
    }
}
