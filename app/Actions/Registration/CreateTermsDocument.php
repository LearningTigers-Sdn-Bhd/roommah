<?php

declare(strict_types=1);

namespace App\Actions\Registration;

use App\Enums\Property\Locale;
use App\Enums\Registration\TermsDocumentKind;
use App\Enums\Registration\TermsPreset;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\Registration\TermsDocument;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class CreateTermsDocument
{
    public function __construct(
        private ApplyTermsPreset $applyTermsPreset,
    ) {}

    public function __invoke(
        Property $property,
        User $actor,
        TermsDocumentKind $kind,
        string $name,
        ?TermsPreset $preset = null,
    ): TermsDocument {
        return DB::transaction(function () use ($property, $actor, $kind, $name, $preset): TermsDocument {
            $property = Property::query()->lockForUpdate()->findOrFail($property->id);

            $document = new TermsDocument([
                'kind' => $kind,
                'name' => trim($name),
                'is_default' => false,
            ]);
            $document->property_id = $property->id;
            $document->save();

            foreach (Locale::cases() as $locale) {
                ($this->applyTermsPreset)($document, $locale, null, $preset);
            }

            activity()
                ->performedOn($document)
                ->causedBy($actor)
                ->event('terms_document.created')
                ->withProperties([
                    'kind' => $kind->value,
                    'name' => $document->name,
                    'preset' => $preset?->value,
                ])
                ->tap(static function (Activity $activity) use ($property): void {
                    $activity->property_id = $property->id;
                })
                ->log('Terms document created');

            return $document;
        });
    }
}
