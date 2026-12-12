<?php

declare(strict_types=1);

namespace App\Http\Controllers\Guests;

use App\Data\Guests\GuestRowData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Guests\GuestDocumentSearchRequest;
use App\Models\Property\Property;
use App\Services\Guests\GuestDirectory;
use Illuminate\Http\JsonResponse;
use Spatie\LaravelData\PaginatedDataCollection;

final class GuestDocumentSearchController extends Controller
{
    public function __invoke(GuestDocumentSearchRequest $request, Property $property, GuestDirectory $directory): JsonResponse
    {
        $page = $directory->forDocument($property, (string) $request->validated('number'), (int) $request->validated('page', 1));

        return response()->json(GuestRowData::collect($page, PaginatedDataCollection::class))
            ->header('Cache-Control', 'private, no-store');
    }
}
