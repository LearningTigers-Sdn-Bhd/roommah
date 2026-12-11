<?php

declare(strict_types=1);

namespace App\Http\Controllers\Platform;

use App\Actions\Platform\CreateAmenity;
use App\Actions\Platform\ReorderAmenities;
use App\Actions\Platform\SetAmenityActive;
use App\Actions\Platform\UpdateAmenity;
use App\Data\Platform\AmenityCategoryData;
use App\Data\Platform\AmenityData;
use App\Enums\Platform\AmenityType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Platform\AmenityRequest;
use App\Http\Requests\Platform\ReorderAmenitiesRequest;
use App\Http\Requests\Platform\SetAmenityActiveRequest;
use App\Models\Platform\Amenity;
use App\Models\Platform\AmenityCategory;
use App\Models\User;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The shared amenity list. The list is bounded (about 500), so it loads once and the
 * browser filters it.
 */
final class AdminAmenityController extends Controller
{
    public function index(): Response
    {
        $amenities = Amenity::query()
            ->with('category')
            ->ordered()
            ->get()
            ->map(static fn (Amenity $amenity): AmenityData => AmenityData::fromAmenity($amenity))
            ->values()
            ->all();

        $categories = AmenityCategory::query()
            ->withCount('amenities')
            ->ordered()
            ->get()
            ->map(static fn (AmenityCategory $category): AmenityCategoryData => AmenityCategoryData::fromAmenityCategory($category))
            ->values()
            ->all();

        return Inertia::render('admin/amenities/index', [
            'amenities' => $amenities,
            'categories' => $categories,
            'typeOptions' => AmenityType::options(),
        ]);
    }

    public function store(AmenityRequest $request, CreateAmenity $createAmenity): RedirectResponse
    {
        /** @var User $admin */
        $admin = $request->user();
        $category = $request->category();

        $amenity = $createAmenity($admin, (string) $request->validated('name'), $category);

        Toast::success(__(':name added.', ['name' => $amenity->name]));

        return back(fallback: route('admin.amenities.index'));
    }

    public function update(AmenityRequest $request, Amenity $amenity, UpdateAmenity $updateAmenity): RedirectResponse
    {
        /** @var User $admin */
        $admin = $request->user();
        $category = $request->category();

        $updateAmenity($admin, $amenity, (string) $request->validated('name'), $category);

        Toast::success(__('Amenity saved.'));

        return back(fallback: route('admin.amenities.index'));
    }

    public function active(SetAmenityActiveRequest $request, Amenity $amenity, SetAmenityActive $setAmenityActive): RedirectResponse
    {
        /** @var User $admin */
        $admin = $request->user();

        $setAmenityActive($admin, $amenity, $request->boolean('active'));

        Toast::success(__('Amenity saved.'));

        return back(fallback: route('admin.amenities.index'));
    }

    public function reorder(ReorderAmenitiesRequest $request, ReorderAmenities $reorderAmenities): RedirectResponse
    {
        /** @var User $admin */
        $admin = $request->user();
        /** @var array{order: list<int>} $validated */
        $validated = $request->validated();

        $reorderAmenities($admin, array_map(intval(...), $validated['order']));

        Toast::success(__('Amenity order saved.'));

        return back(fallback: route('admin.amenities.index'));
    }
}
