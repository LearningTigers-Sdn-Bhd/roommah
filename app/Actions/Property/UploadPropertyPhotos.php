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
        $validated = [];

        foreach ($files as $file) {
            $validated[] = [
                'file' => $file,
                'extension' => $this->validator->validatePhoto($file),
            ];
        }

        DB::transaction(function () use ($actor, $property, $validated): void {
            $locked = Property::query()->lockForUpdate()->findOrFail($property->id);
            $currentCount = $locked->getMedia(Property::PHOTOS)->count();

            if ($currentCount + count($validated) > Property::PHOTO_LIMIT) {
                throw ActionRefused::because(
                    __('A property can have at most :limit photos. Remove existing photos before uploading more.', ['limit' => Property::PHOTO_LIMIT]),
                    'photo_limit_exceeded',
                );
            }

            foreach ($validated as $item) {
                $clean = $this->sanitizer->sanitize($item['file']->getRealPath(), $item['extension']);

                try {
                    $locked->addMedia($clean)
                        ->usingFileName(Str::uuid().'.'.$item['extension'])
                        ->toMediaCollection(Property::PHOTOS);
                } finally {
                    @unlink($clean);
                }
            }

            activity()
                ->performedOn($locked)
                ->causedBy($actor)
                ->event('property.updated')
                ->withProperties(['changed' => ['photos'], 'added' => count($validated)])
                ->tap(function (Activity $activity) use ($locked): void {
                    $activity->property_id = $locked->id;
                })
                ->log('Property photos uploaded');
        });
    }
}
