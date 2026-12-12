<?php

declare(strict_types=1);

namespace App\Actions\Guests;

use App\Models\Guests\Guest;
use App\Models\Guests\GuestIdentityDocument;
use App\Models\Platform\Activity;
use App\Models\Property\PropertySetting;
use Illuminate\Support\Facades\DB;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Throwable;

final class PurgeExpiredIdentityScans
{
    public function __construct(private IdentityScanStorage $storage) {}

    /**
     * Delete front and back scan files strictly older than each property's `id_document_retention_days`.
     * Keeps the document row and its encrypted number/HMAC. One property failing does not stop others.
     */
    public function __invoke(): int
    {
        $this->storage->retryPending();
        $deleted = 0;

        PropertySetting::query()
            ->whereNotNull('id_document_retention_days')
            ->orderBy('id')
            ->each(function (PropertySetting $settings) use (&$deleted): void {
                if ($settings->id_document_retention_days === null) {
                    return;
                }

                try {
                    $deleted += $this->purgeProperty($settings->property_id, $settings->id_document_retention_days);
                } catch (Throwable $exception) {
                    report($exception);
                }
            });

        return $deleted;
    }

    private function purgeProperty(int $propertyId, int $retentionDays): int
    {
        $deleted = 0;
        $cutoff = now()->subDays($retentionDays);
        $expiredGuestIds = GuestIdentityDocument::query()
            ->where('property_id', $propertyId)
            ->whereHas('media', fn ($query) => $query
                ->whereIn('collection_name', [GuestIdentityDocument::FRONT_SCAN, GuestIdentityDocument::BACK_SCAN])
                ->where('created_at', '<', $cutoff))
            ->select('guest_id');

        Guest::query()->where('property_id', $propertyId)->whereIn('id', $expiredGuestIds)
            ->eachById(function (Guest $guest) use ($cutoff, $retentionDays, &$deleted): void {
                $deleted += DB::transaction(function () use ($guest, $cutoff, $retentionDays): int {
                    $locked = Guest::query()->where('property_id', $guest->property_id)->lockForUpdate()->findOrFail($guest->id);
                    $scans = Media::query()
                        ->where('model_type', (new GuestIdentityDocument)->getMorphClass())
                        ->whereIn('model_id', $locked->documents()->select('id'))
                        ->whereIn('collection_name', [GuestIdentityDocument::FRONT_SCAN, GuestIdentityDocument::BACK_SCAN])
                        ->where('created_at', '<', $cutoff)
                        ->get();

                    if ($scans->isEmpty()) {
                        return 0;
                    }

                    $this->storage->retire($scans);
                    activity()->performedOn($locked)->event('guest.document_scans_purged')
                        ->withProperties([
                            'property_id' => $locked->property_id,
                            'document_ids' => $scans->pluck('model_id')->unique()->values()->all(),
                            'scans_deleted' => $scans->count(),
                            'retention_days' => $retentionDays,
                        ])
                        ->tap(static function (Activity $activity) use ($locked): void {
                            $activity->property_id = $locked->property_id;
                        })
                        ->log('Expired ID scans retired');

                    return $scans->count();
                });
            });

        return $deleted;
    }
}
