<?php

declare(strict_types=1);

namespace App\Actions\Registration;

use App\Models\Platform\Activity;
use App\Models\Registration\RegistrationCard;
use App\Models\Registration\TermsDocument;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

final class DeleteTermsDocument
{
    /**
     * Delete a non-default, unreferenced terms document with all its versions.
     * Returns false without deleting when the document is default or referenced.
     */
    public function __invoke(TermsDocument $document, User $actor): bool
    {
        try {
            return DB::transaction(function () use ($document, $actor): bool {
                $document = TermsDocument::query()->where('property_id', $document->property_id)->lockForUpdate()->findOrFail($document->id);

                $usedByCards = RegistrationCard::query()
                    ->where('property_id', $document->property_id)
                    ->whereIn('terms_id', $document->versions()->select('id'))
                    ->exists();

                if ($document->is_default || $document->roomTypes()->exists() || $usedByCards) {
                    return false;
                }

                $propertyId = $document->property_id;
                $name = $document->name;

                $document->delete();

                activity()
                    ->performedOn($document)
                    ->causedBy($actor)
                    ->event('terms_document.deleted')
                    ->withProperties(['name' => $name])
                    ->tap(static function (Activity $activity) use ($propertyId): void {
                        $activity->property_id = $propertyId;
                    })
                    ->log('Terms document deleted');

                return true;
            });
        } catch (QueryException $exception) {
            if ($exception->getCode() === '23503') {
                return false;
            }

            throw $exception;
        }
    }
}
