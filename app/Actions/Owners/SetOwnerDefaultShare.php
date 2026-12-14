<?php

declare(strict_types=1);

namespace App\Actions\Owners;

use App\Models\Property\Property;
use App\Models\Property\PropertySetting;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class SetOwnerDefaultShare
{
    public function __construct(private readonly LogOwnerEvent $log) {}

    /**
     * Sets the share a new ownership starts with. Existing ownerships keep their own share.
     */
    public function __invoke(Property $property, User $actor, string $share): bool
    {
        return DB::transaction(function () use ($property, $actor, $share): bool {
            $settings = PropertySetting::query()->where('property_id', $property->id)->lockForUpdate()->firstOrFail();
            $settings->owner_default_share_percent = $share;

            if (! $settings->isDirty()) {
                return false;
            }

            $settings->save();

            ($this->log)($settings, $actor, $property->id, 'owner-statement.default-share-set', 'Default owner share set', ['owner_default_share_percent' => $settings->owner_default_share_percent]);

            return true;
        });
    }
}
