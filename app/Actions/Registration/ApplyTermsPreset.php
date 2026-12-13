<?php

declare(strict_types=1);

namespace App\Actions\Registration;

use App\Enums\Property\Locale;
use App\Enums\Property\PropertyType;
use App\Enums\Registration\TermsPreset;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\Registration\RegistrationCardTerms;
use App\Models\Registration\TermsDocument;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class ApplyTermsPreset
{
    /**
     * Copy a template into a document as its next published version in one language.
     * Returns null when the latest version already has identical text.
     */
    public function __invoke(
        TermsDocument $document,
        Locale $locale,
        ?User $actor,
        ?TermsPreset $preset = null,
    ): ?RegistrationCardTerms {
        return DB::transaction(function () use ($document, $locale, $actor, $preset): ?RegistrationCardTerms {
            $document = TermsDocument::query()->where('property_id', $document->property_id)->lockForUpdate()->findOrFail($document->id);
            $property = Property::query()->findOrFail($document->property_id);
            $preset ??= TermsPreset::forPropertyType($property->type ?? PropertyType::Hotel);
            $withMalaysianItems = strtoupper((string) $property->country_code) === 'MY';
            $body = $preset->body($locale, $withMalaysianItems, $document->kind);

            $latest = $document->versions()
                ->forLocale($locale)
                ->orderByDesc('version')
                ->first();

            if ($latest !== null && $this->same($latest->body, $body)) {
                return null;
            }

            $terms = $document->versions()->create([
                'locale' => $locale,
                'version' => ($latest->version ?? 0) + 1,
                'body' => $body,
                'preset' => $preset,
                'preset_version' => $preset->version($locale, $document->kind),
                'published_at' => now(),
                'published_by' => $actor?->id,
            ]);

            if ($actor !== null) {
                activity()
                    ->performedOn($document)
                    ->causedBy($actor)
                    ->event("{$document->kind->value}.template_applied")
                    ->withProperties([
                        'locale' => $locale->value,
                        'version' => $terms->version,
                        'preset' => $preset->value,
                    ])
                    ->tap(static function (Activity $activity) use ($property): void {
                        $activity->property_id = $property->id;
                    })
                    ->log("{$document->kind->label()} template applied");
            }

            return $terms;
        });
    }

    private function same(string $a, string $b): bool
    {
        return trim(str_replace("\r\n", "\n", $a)) === trim(str_replace("\r\n", "\n", $b));
    }
}
