<?php

declare(strict_types=1);

namespace App\Actions\Owners;

use App\Enums\Reservations\BookingSourceType;
use App\Exceptions\ActionRefused;
use App\Models\Property\Property;
use App\Models\Reservations\BookingSource;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class SetOtaCommission
{
    public function __construct(private readonly LogOwnerEvent $log) {}

    /**
     * Sets the commission an OTA booking source takes. Other sources take none, so they refuse a percent.
     */
    public function __invoke(Property $property, User $actor, BookingSource $source, string $percent): bool
    {
        return DB::transaction(function () use ($property, $actor, $source, $percent): bool {
            $locked = BookingSource::query()->where('property_id', $property->id)->lockForUpdate()->findOrFail($source->id);

            if ($locked->type !== BookingSourceType::Ota) {
                throw ActionRefused::because(__('Only OTA booking sources can carry a commission.'), 'commission_not_ota');
            }

            $locked->ota_commission_percent = $percent;

            if (! $locked->isDirty()) {
                return false;
            }

            $locked->save();

            ($this->log)($locked, $actor, $property->id, 'owner-statement.ota-commission-set', 'OTA commission set', [
                'booking_source_id' => $locked->id,
                'ota_commission_percent' => $locked->ota_commission_percent,
            ]);

            return true;
        });
    }
}
