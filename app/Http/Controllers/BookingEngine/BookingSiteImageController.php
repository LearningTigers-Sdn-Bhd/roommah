<?php

declare(strict_types=1);

namespace App\Http\Controllers\BookingEngine;

use App\Actions\BookingEngine\StoreBookingSiteImage;
use App\Http\Controllers\Controller;
use App\Http\Requests\BookingEngine\StoreBookingSiteImageRequest;
use App\Models\Property\Property;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\UploadedFile;

final class BookingSiteImageController extends Controller
{
    public function __invoke(StoreBookingSiteImageRequest $request, Property $property, string $slot, StoreBookingSiteImage $store): RedirectResponse
    {
        $file = $request->validated('image');
        $media = $request->validated('media_id');
        $store($property, $slot, $file instanceof UploadedFile ? $file : null, $media === null ? null : (int) $media);

        return back(303);
    }
}
