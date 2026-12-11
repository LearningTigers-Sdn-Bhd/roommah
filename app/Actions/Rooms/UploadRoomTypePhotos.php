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

            $this->store($actor, $roomType, $photos);
        } finally {
            foreach ($photos as $photo) {
                @unlink($photo['path']);
            }
        }
    }

    /**
     * @param  list<array{path: string, extension: string}>  $photos
     */
    private function store(User $actor, RoomType $roomType, array $photos): void
    {
        DB::transaction(function () use ($actor, $roomType, $photos): void {
            $locked = RoomType::query()->lockForUpdate()->findOrFail($roomType->id);

            if ($locked->archived_at !== null) {
                throw ActionRefused::because(
                    __(':name is archived. Restore it before adding photos.', ['name' => $locked->name]),
                    'room_type_archived',
                );
            }

            if ($locked->getMedia(RoomType::PHOTOS)->count() + count($photos) > RoomType::PHOTO_LIMIT) {
                throw ActionRefused::because(
                    __('A room type can have at most :limit photos. Remove a photo before uploading more.', ['limit' => RoomType::PHOTO_LIMIT]),
                    'photo_limit_exceeded',
                );
            }

            foreach ($photos as $photo) {
                $locked->addMedia($photo['path'])
                    ->usingFileName(Str::uuid().'.'.$photo['extension'])
                    ->toMediaCollection(RoomType::PHOTOS);
            }

            activity()
                ->performedOn($locked)
                ->causedBy($actor)
                ->event('room_type.updated')
                ->withProperties(['property_id' => $locked->property_id, 'changed' => ['photos'], 'added' => count($photos)])
                ->tap(fn ($activity) => $activity->property_id = $locked->property_id)
                ->log('Room type photos uploaded');
        });
    }
}
