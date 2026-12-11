<?php

declare(strict_types=1);

namespace App\Http\Controllers\Property;

use App\Actions\Property\RemovePropertyPhoto;
use App\Actions\Property\ReorderPropertyPhotos;
use App\Actions\Property\UploadPropertyPhotos;
use App\Data\Property\PropertyMediaData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Property\ReorderPropertyPhotosRequest;
use App\Http\Requests\Property\UploadPropertyPhotosRequest;
use App\Models\Property\Property;
use App\Models\User;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class PropertyPhotoController extends Controller
{
    public function index(Property $property): Response
    {
        $photos = $property->getMedia(Property::PHOTOS)
            ->map(static fn (Media $media): PropertyMediaData => PropertyMediaData::fromMedia(
                $media,
                route('property.settings.photos.show', ['property' => $property->code, 'media' => $media->id]),
            ))
            ->values()
            ->all();

        return Inertia::render('property/settings/photos', [
            'photos' => $photos,
            'limit' => Property::PHOTO_LIMIT,
        ]);
    }

    public function show(Property $property, int $media): StreamedResponse
    {
        $item = $property->getMedia(Property::PHOTOS)->firstWhere('id', $media);

        if (! $item instanceof Media) {
            abort(404);
        }

        $disk = Storage::disk($item->disk);
        $path = $item->getPathRelativeToRoot();

        if (! $disk->exists($path)) {
            abort(404);
        }

        return $disk->response($path, $item->file_name, [
            'Content-Type' => $item->mime_type ?? 'application/octet-stream',
            'Cache-Control' => 'private, max-age=300',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function store(
        UploadPropertyPhotosRequest $request,
        Property $property,
        UploadPropertyPhotos $uploadPhotos,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        /** @var list<UploadedFile> $files */
        $files = array_values($request->file('photos', []));

        $uploadPhotos($actor, $property, $files);

        Toast::success(__('Property photos uploaded.'));

        return to_route('property.settings.photos.index', ['property' => $property->code]);
    }

    public function reorder(
        ReorderPropertyPhotosRequest $request,
        Property $property,
        ReorderPropertyPhotos $reorderPhotos,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        /** @var array{order: list<int>} $validated */
        $validated = $request->validated();

        $reorderPhotos($actor, $property, array_map(intval(...), $validated['order']));

        Toast::success(__('Photo order saved.'));

        return to_route('property.settings.photos.index', ['property' => $property->code]);
    }

    public function destroy(
        Request $request,
        Property $property,
        int $media,
        RemovePropertyPhoto $removePhoto,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        $removePhoto($actor, $property, $media);

        Toast::success(__('Photo removed.'));

        return to_route('property.settings.photos.index', ['property' => $property->code]);
    }
}
