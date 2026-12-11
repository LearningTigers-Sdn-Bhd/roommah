<?php

declare(strict_types=1);

namespace App\Actions\Platform;

use App\Exceptions\ActionRefused;
use App\Models\Platform\Amenity;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class SetAmenityActive
{
    /**
     * Retire an amenity or bring it back. A retired amenity leaves the pickers and stays
     * where it is already ticked.
     */
    public function __invoke(User $admin, Amenity $amenity, bool $active): void
    {
        DB::transaction(function () use ($admin, $amenity, $active): void {
            $locked = Amenity::query()->lockForUpdate()->findOrFail($amenity->id);

            if ($locked->active === $active) {
                throw ActionRefused::because(
                    $active
                        ? __('This amenity is already active. Reload the page and try again.')
                        : __('This amenity is already retired. Reload the page and try again.'),
                    'amenity_state_unchanged',
                );
            }

            $locked->update(['active' => $active]);

            activity()
                ->performedOn($locked)
                ->causedBy($admin)
                ->event($active ? 'amenity.activated' : 'amenity.retired')
                ->log($active ? 'Amenity brought back' : 'Amenity retired');
        });
    }
}
