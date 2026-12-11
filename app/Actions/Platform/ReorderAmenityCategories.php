<?php

declare(strict_types=1);

namespace App\Actions\Platform;

use App\Exceptions\ActionRefused;
use App\Models\Platform\AmenityCategory;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class ReorderAmenityCategories
{
    /**
     * Set the display order of every category. The ids must be exactly the categories that
     * exist now.
     *
     * @param  list<int>  $orderedIds
     */
    public function __invoke(User $admin, array $orderedIds): void
    {
        DB::transaction(function () use ($admin, $orderedIds): void {
            $existing = AmenityCategory::query()->lockForUpdate()->orderBy('position')->orderBy('id')->pluck('id')->all();

            if (count($orderedIds) !== count($existing) || array_diff($orderedIds, $existing) !== [] || array_diff($existing, $orderedIds) !== []) {
                throw ActionRefused::because(
                    __('The category list changed. Reload the page and try again.'),
                    'amenity_category_order_changed',
                );
            }

            if ($existing === $orderedIds) {
                return;
            }

            foreach ($orderedIds as $index => $id) {
                AmenityCategory::query()->whereKey($id)->update(['position' => $index + 1]);
            }

            activity()
                ->causedBy($admin)
                ->event('amenity_category.reordered')
                ->withProperties(['order' => $orderedIds])
                ->log('Amenity categories reordered');
        });
    }
}
