<?php

declare(strict_types=1);

namespace App\Http\Controllers\Property;

use App\Actions\Property\RemovePropertyLogo;
use App\Actions\Property\UploadPropertyLogo;
use App\Http\Controllers\Controller;
use App\Http\Requests\Property\UploadPropertyLogoRequest;
use App\Models\Property\Property;
use App\Models\User;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class PropertyLogoController extends Controller
{
    public function show(Property $property): StreamedResponse
    {
        $media = $property->getFirstMedia(Property::LOGO);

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
        UploadPropertyLogoRequest $request,
        Property $property,
        UploadPropertyLogo $uploadLogo,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        /** @var UploadedFile $file */
        $file = $request->file('logo');

        $uploadLogo($actor, $property, $file);

        Toast::success(__('Property logo updated.'));

        return to_route('property.settings.profile', ['property' => $property->code]);
    }

    public function destroy(
        Request $request,
        Property $property,
        RemovePropertyLogo $removeLogo,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        $removeLogo($actor, $property);

        Toast::success(__('Property logo removed.'));

        return to_route('property.settings.profile', ['property' => $property->code]);
    }
}
