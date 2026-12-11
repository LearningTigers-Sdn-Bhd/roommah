<?php

declare(strict_types=1);

namespace App\Http\Controllers\Platform;

use App\Actions\Platform\CreateAmenityCategory;
use App\Actions\Platform\DeleteAmenityCategory;
use App\Actions\Platform\ReorderAmenityCategories;
use App\Actions\Platform\UpdateAmenityCategory;
use App\Enums\Platform\AmenityType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Platform\AmenityCategoryRequest;
use App\Http\Requests\Platform\ReorderAmenityCategoriesRequest;
use App\Models\Platform\AmenityCategory;
use App\Models\User;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;

/**
 * The categories tab of the shared amenity list.
 */
final class AdminAmenityCategoryController extends Controller
{
    public function store(AmenityCategoryRequest $request, CreateAmenityCategory $createCategory): RedirectResponse
    {
        /** @var User $admin */
        $admin = $request->user();

        $category = $createCategory(
            $admin,
            (string) $request->validated('name'),
            AmenityType::from((string) $request->validated('type')),
        );

        Toast::success(__(':name added.', ['name' => $category->name]));

        return back(fallback: route('admin.amenities.index'));
    }

    public function update(
        AmenityCategoryRequest $request,
        AmenityCategory $amenityCategory,
        UpdateAmenityCategory $updateCategory,
    ): RedirectResponse {
        /** @var User $admin */
        $admin = $request->user();

        $updateCategory($admin, $amenityCategory, (string) $request->validated('name'));

        Toast::success(__('Category saved.'));

        return back(fallback: route('admin.amenities.index'));
    }

    public function reorder(
        ReorderAmenityCategoriesRequest $request,
        ReorderAmenityCategories $reorderCategories,
    ): RedirectResponse {
        /** @var User $admin */
        $admin = $request->user();
        /** @var array{order: list<int>} $validated */
        $validated = $request->validated();

        $reorderCategories($admin, array_map(intval(...), $validated['order']));

        Toast::success(__('Category order saved.'));

        return back(fallback: route('admin.amenities.index'));
    }

    public function destroy(
        AmenityCategory $amenityCategory,
        DeleteAmenityCategory $deleteCategory,
    ): RedirectResponse {
        /** @var User $admin */
        $admin = request()->user();

        $name = $amenityCategory->name;
        $deleteCategory($admin, $amenityCategory);

        Toast::success(__(':name deleted.', ['name' => $name]));

        return back(fallback: route('admin.amenities.index'));
    }
}
