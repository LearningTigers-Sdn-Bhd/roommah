<?php

declare(strict_types=1);

namespace App\Observers\Platform;

use App\Http\Middleware\RunSupportView;
use App\Models\Platform\Activity;
use App\Models\User;
use App\Services\Onboarding\SupportAccess;
use Illuminate\Http\Request;

final class UseSupportActor
{
    public function __construct(
        private readonly Request $request,
        private readonly SupportAccess $access,
    ) {}

    public function creating(Activity $activity): void
    {
        $actor = $this->request->attributes->get(RunSupportView::ACTOR);
        if ($actor instanceof User) {
            $activity->causer()->associate($actor);
            $activity->properties = collect($activity->properties ?? [])->put('hotel_name', $this->access->hotelName($actor));
        }
    }
}
