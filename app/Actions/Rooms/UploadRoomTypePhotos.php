<?php

declare(strict_types=1);

namespace App\Actions\Rooms;

use App\Exceptions\ActionRefused;
use App\Models\Rooms\RoomType;
use App\Models\User;
use App\Services\Property\PropertyMediaValidator;
use App\Support\PhotoSanitizer;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class UploadRoomTypePhotos
{
    public function __construct(
        private PropertyMediaValidator $validator,
        private PhotoSanitizer $sanitizer,
    ) {}

    /**
     * Add photos after the existing ones. The limit is checked with the room type locked,
     * so two uploads at once cannot pass it.
     *
     * @param  list<UploadedFile>  $files
     */
    public function __invoke(User $actor, RoomType $roomType, array $files): void
    {
        $validated = [];

        foreach ($files as $file) {
            $validated[] = [
                'file' => $file,
                'extension' => $this->validator->validatePhoto($file),
            ];
        }

        DB::transaction(function () use ($actor, $roomType, $validated): void {
            $locked = RoomType::query()->lockForUpdate()->findOrFail($roomType->id);

            if ($locked->archived_at !== null) {
                throw ActionRefused::because(
                    __(':name is archived. Restore it before adding photos.', ['name' => $locked->name]),
                    'room_type_archived',
                );
            }

            if ($locked->getMedia(RoomType::PHOTOS)->count() + count($validated) > RoomType::PHOTO_LIMIT) {
                throw ActionRefused::because(
                    __('A room type can have at most :limit photos. Remove a photo before uploading more.', ['limit' => RoomType::PHOTO_LIMIT]),
                    'photo_limit_exceeded',
                );
            }

            foreach ($validated as $item) {
                $clean = $this->sanitizer->sanitize((string) $item['file']->getRealPath(), $item['extension']);

                try {
                    $locked->addMedia($clean)
                        ->usingFileName(Str::uuid().'.'.$item['extension'])
                        ->toMediaCollection(RoomType::PHOTOS);
                } finally {
                    @unlink($clean);
                }
            }

            activity()
                ->performedOn($locked)
                ->causedBy($actor)
                ->event('room_type.updated')
                ->withProperties(['property_id' => $locked->property_id, 'changed' => ['photos'], 'added' => count($validated)])
                ->tap(fn ($activity) => $activity->property_id = $locked->property_id)
                ->log('Room type photos uploaded');
        });
    }
}
