<?php

declare(strict_types=1);

namespace App\Http\Controllers\Rooms;

use App\Actions\Rooms\RemoveRoomTypePhoto;
use App\Actions\Rooms\ReorderRoomTypePhotos;
use App\Actions\Rooms\UploadRoomTypePhotos;
use App\Http\Controllers\Controller;
use App\Http\Requests\Rooms\ReorderRoomTypePhotosRequest;
use App\Http\Requests\Rooms\UploadRoomTypePhotosRequest;
use App\Models\Property\Property;
use App\Models\Rooms\RoomType;
use App\Models\User;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class RoomTypePhotoController extends Controller
{
    /**
     * Photos are private, so staff see them through this route while guests wait for the
     * booking engine's public copy.
     */
    public function show(Property $property, RoomType $roomType, int $photo): StreamedResponse
    {
        $media = $roomType->getMedia(RoomType::PHOTOS)->firstWhere('id', $photo);

        if (! $media instanceof Media) {
            abort(404);
        }

        $disk = Storage::disk($media->disk);
        $path = $media->getPathRelativeToRoot();

        if (! $disk->exists($path)) {
            abort(404);
        }

        return $disk->response($path, $media->file_name, [
            'Content-Type' => $media->mime_type ?? 'application/octet-stream',
            'Cache-Control' => 'private, max-age=300',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function store(
        UploadRoomTypePhotosRequest $request,
        Property $property,
        RoomType $roomType,
        UploadRoomTypePhotos $uploadPhotos,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        /** @var list<UploadedFile> $files */
        $files = array_values($request->file('photos', []));

        $uploadPhotos($actor, $roomType, $files);

        Toast::success(__('Photos uploaded.'));

        return back(fallback: route('rooms.room-types.edit', ['property' => $property->code, 'roomType' => $roomType->id]));
    }

    public function reorder(
        ReorderRoomTypePhotosRequest $request,
        Property $property,
        RoomType $roomType,
        ReorderRoomTypePhotos $reorderPhotos,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        /** @var array{order: list<int>} $validated */
        $validated = $request->validated();

        $reorderPhotos($actor, $roomType, array_map(intval(...), $validated['order']));

        Toast::success(__('Photo order saved.'));

        return back(fallback: route('rooms.room-types.edit', ['property' => $property->code, 'roomType' => $roomType->id]));
    }

    public function destroy(
        Property $property,
        RoomType $roomType,
        int $photo,
        RemoveRoomTypePhoto $removePhoto,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = request()->user();

        $removePhoto($actor, $roomType, $photo);

        Toast::success(__('Photo removed.'));

        return back(fallback: route('rooms.room-types.edit', ['property' => $property->code, 'roomType' => $roomType->id]));
    }
}
