<?php

declare(strict_types=1);

namespace App\Http\Controllers\Property;

use App\Http\Controllers\Controller;
use App\Models\Property\Property;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class AdminPropertyMediaController extends Controller
{
    public function logo(Property $property): StreamedResponse
    {
        $media = $property->getFirstMedia(Property::LOGO);

        if (! $media instanceof Media) {
            abort(404);
        }

        return $this->streamPrivate($media);
    }

    public function photo(Property $property, int $media): StreamedResponse
    {
        $item = $property->getMedia(Property::PHOTOS)->firstWhere('id', $media);

        if (! $item instanceof Media) {
            abort(404);
        }

        return $this->streamPrivate($item);
    }

    private function streamPrivate(Media $media): StreamedResponse
    {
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
}
