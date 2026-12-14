<?php

declare(strict_types=1);

namespace App\Actions\Owners;

use App\Exceptions\ActionRefused;
use App\Models\Owners\RoomOwnerContract;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class EndRoomOwnerContract
{
    public function __construct(private readonly LogOwnerEvent $log) {}

    /**
     * Sets the last night of an ongoing ownership. The last night belongs to the old owner.
     */
    public function __invoke(User $actor, RoomOwnerContract $contract, CarbonImmutable $endsOn): void
    {
        DB::transaction(function () use ($actor, $contract, $endsOn): void {
            $locked = RoomOwnerContract::query()->where('property_id', $contract->property_id)->with('unitOwner')->lockForUpdate()->findOrFail($contract->id);

            if ($locked->ends_on !== null) {
                throw ActionRefused::because(__('This ownership has already ended.'), 'ownership_ended');
            }

            if ($endsOn->lessThan($locked->starts_on)) {
                throw ActionRefused::because(__('The last night owned cannot be before the ownership started.'), 'ownership_dates');
            }

            $locked->forceFill(['ends_on' => $endsOn])->save();

            ($this->log)($locked->unitOwner, $actor, $locked->property_id, 'unit-owner.ownership-ended', 'Unit ownership ended', [
                'room_id' => $locked->room_id,
                'contract_id' => $locked->id,
                'ends_on' => $endsOn->toDateString(),
            ]);
        });
    }
}
