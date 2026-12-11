<?php

declare(strict_types=1);

namespace App\Actions\Property;

use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\Property\PropertyMediaValidator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

final class UploadPropertyLogo
{
    public function __construct(
        private PropertyMediaValidator $validator,
    ) {}

    public function __invoke(User $actor, Property $property, UploadedFile $file): Media
    {
        $extension = $this->validator->validateLogo($file);

        $media = $property->addMedia($file)
            ->usingFileName(Str::uuid().'.'.$extension)
            ->toMediaCollection(Property::LOGO);

        activity()
            ->performedOn($property)
            ->causedBy($actor)
            ->event('property.updated')
            ->withProperties(['changed' => ['logo']])
            ->tap(function (Activity $activity) use ($property): void {
                $activity->property_id = $property->id;
            })
            ->log('Property logo uploaded');

        return $media;
    }
}
