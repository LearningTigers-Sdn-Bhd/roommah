<?php

declare(strict_types=1);

namespace App\Actions\Property;

use App\Exceptions\ActionRefused;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\Property\PropertyMediaValidator;
use App\Support\PhotoSanitizer;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class UploadPropertyPhotos
{
    public function __construct(
        private PropertyMediaValidator $validator,
        private PhotoSanitizer $sanitizer,
    ) {}

    /**
     * @param  list<UploadedFile>  $files
     */
    public function __invoke(User $actor, Property $property, array $files): void
    {
        $photos = [];

        try {
            // Re-encoding is slow, so it happens before any row is locked.
            foreach ($files as $file) {
                $extension = $this->validator->validatePhoto($file);
                $photos[] = [
                    'path' => $this->sanitizer->sanitize((string) $file->getRealPath(), $extension),
                    'extension' => $extension,
                ];
            }

            $this->store($actor, $property, $photos);
        } finally {
            foreach ($photos as $photo) {
                @unlink($photo['path']);
            }
        }
    }

    /**
     * @param  list<array{path: string, extension: string}>  $photos
     */
    private function store(User $actor, Property $property, array $photos): void
    {
        DB::transaction(function () use ($actor, $property, $photos): void {
            $locked = Property::query()->lockForUpdate()->findOrFail($property->id);
            $currentCount = $locked->getMedia(Property::PHOTOS)->count();

            if ($currentCount + count($photos) > Property::PHOTO_LIMIT) {
                throw ActionRefused::because(
                    __('A property can have at most :limit photos. Remove existing photos before uploading more.', ['limit' => Property::PHOTO_LIMIT]),
                    'photo_limit_exceeded',
                );
            }

            foreach ($photos as $photo) {
                $locked->addMedia($photo['path'])
                    ->usingFileName(Str::uuid().'.'.$photo['extension'])
                    ->toMediaCollection(Property::PHOTOS);
            }

            activity()
                ->performedOn($locked)
                ->causedBy($actor)
                ->event('property.updated')
                ->withProperties(['changed' => ['photos'], 'added' => count($photos)])
                ->tap(function (Activity $activity) use ($locked): void {
                    $activity->property_id = $locked->id;
                })
                ->log('Property photos uploaded');
        });
    }
}
