<?php

declare(strict_types=1);

namespace App\Actions\Registration;

use App\Enums\Property\Locale;
use App\Models\Platform\Activity;
use App\Models\Registration\RegistrationCardTerms;
use App\Models\Registration\TermsDocument;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class PublishRegistrationTerms
{
    /**
     * Publish text as the next immutable version of a document in one language.
     * Returns null without writing when identical to the latest version.
     */
    public function __invoke(
        TermsDocument $document,
        Locale $locale,
        User $actor,
        string $body,
    ): ?RegistrationCardTerms {
        $normalized = trim(str_replace("\r\n", "\n", $body));

        return DB::transaction(function () use ($document, $locale, $actor, $normalized): ?RegistrationCardTerms {
            $document = TermsDocument::query()->where('property_id', $document->property_id)->lockForUpdate()->findOrFail($document->id);
            $latest = $document->versions()
                ->forLocale($locale)
                ->orderByDesc('version')
                ->first();

            if ($latest !== null && trim(str_replace("\r\n", "\n", $latest->body)) === $normalized) {
                return null;
            }

            $terms = $document->versions()->create([
                'locale' => $locale,
                'version' => ($latest->version ?? 0) + 1,
                'body' => $normalized,
                'published_at' => now(),
                'published_by' => $actor->id,
            ]);

            activity()
                ->performedOn($document)
                ->causedBy($actor)
                ->event("{$document->kind->value}.published")
                ->withProperties([
                    'locale' => $locale->value,
                    'version' => $terms->version,
                ])
                ->tap(static function (Activity $activity) use ($document): void {
                    $activity->property_id = $document->property_id;
                })
                ->log("{$document->kind->label()} published");

            return $terms;
        });
    }
}
