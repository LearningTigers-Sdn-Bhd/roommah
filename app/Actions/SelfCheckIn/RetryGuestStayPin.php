<?php

declare(strict_types=1);

namespace App\Actions\SelfCheckIn;

use App\Exceptions\ActionRefused;
use App\Jobs\DoorLocks\SyncStayPasscodesJob;
use App\Models\Property\Property;
use App\Services\SelfCheckIn\GuestStayPin;
use App\Services\SelfCheckIn\StayAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

final class RetryGuestStayPin
{
    public function __construct(private StayAccess $access, private GuestStayPin $pin) {}

    public function __invoke(Property $property, int $grantId): void
    {
        DB::transaction(function () use ($property, $grantId): void {
            $unit = $this->access->resolve($property, $grantId, forUpdate: true);
            if ($unit === null) {
                throw ActionRefused::because(__('Stay access unavailable.'), 'stay_access_unavailable', 404);
            }

            if (! $this->pin->for($property, $grantId)->retryable) {
                throw ActionRefused::because(__('A PIN retry is unavailable. Ask the front desk for help.'), 'pin_retry_unavailable', 409);
            }

            $key = "guest-pin-retry:{$property->id}:{$unit->id}";
            if (RateLimiter::tooManyAttempts($key, 3)) {
                throw ActionRefused::because(__('Try again later or ask the front desk for help.'), 'pin_retry_limit', 429);
            }

            RateLimiter::hit($key, 600);
            SyncStayPasscodesJob::dispatch($property->id, $unit->id)->afterCommit();
        });
    }
}
