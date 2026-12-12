<?php

declare(strict_types=1);

namespace App\Actions\Guests;

use App\Models\Guests\Guest;
use App\Models\Guests\GuestIdentityDocument;
use App\Models\Platform\Activity;
use App\Models\Property\PropertySetting;
use Illuminate\Database\Eloquent\Collection;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Throwable;

final class PurgeExpiredIdentityScans
{
    /**
     * Delete front and back scan files strictly older than each property's `id_document_retention_days`.
     * Keeps the document row and its encrypted number/HMAC. One property failing does not stop others.
     */
    public function __invoke(): int
    {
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
        $documentIds = GuestIdentityDocument::query()
            ->where('property_id', $propertyId)
            ->select('id');

        /** @var Collection<int, Media> $expired */
        $expired = Media::query()
            ->where('model_type', (new GuestIdentityDocument)->getMorphClass())
            ->whereIn('model_id', $documentIds)
            ->whereIn('collection_name', [GuestIdentityDocument::FRONT_SCAN, GuestIdentityDocument::BACK_SCAN])
            ->where('created_at', '<', now()->subDays($retentionDays))
            ->get();

        if ($expired->isEmpty()) {
            return 0;
        }

        $documents = GuestIdentityDocument::query()
            ->whereIn('id', $expired->pluck('model_id')->unique())
            ->get()
            ->keyBy('id');

        $grouped = $expired->groupBy(static fn (Media $media): int => (int) $documents[$media->model_id]->guest_id);

        foreach ($grouped as $guestId => $scans) {
            /** @var Collection<int, Media> $scans */
            foreach ($scans as $media) {
                $media->delete();
            }

            $guest = Guest::query()->findOrFail($guestId);

            activity()
                ->performedOn($guest)
                ->event('guest.document_scans_purged')
                ->withProperties([
                    'property_id' => $propertyId,
                    'document_ids' => $scans->pluck('model_id')->unique()->values()->all(),
                    'scans_deleted' => $scans->count(),
                    'retention_days' => $retentionDays,
                ])
                ->tap(static function (Activity $activity) use ($propertyId): void {
                    $activity->property_id = $propertyId;
                })
                ->log('Expired ID scans deleted');
        }

        return $expired->count();
    }
}
