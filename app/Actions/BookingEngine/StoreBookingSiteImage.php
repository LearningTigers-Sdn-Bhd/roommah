<?php

declare(strict_types=1);

namespace App\Actions\BookingEngine;

use App\Enums\BookingEngine\BookingEngineMode;
use App\Exceptions\ActionRefused;
use App\Models\BookingEngine\PropertyBookingSite;
use App\Models\Property\Property;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class StoreBookingSiteImage
{
    public function __invoke(Property $property, string $slot, ?UploadedFile $file, ?int $mediaId): void
    {
        DB::transaction(function () use ($property, $slot, $file, $mediaId): void {
            $site = PropertyBookingSite::query()->where('property_id', $property->id)->with(['siteTemplate.slots', 'media'])->lockForUpdate()->first();

            if ($site?->mode !== BookingEngineMode::Microsite || ! $site->siteTemplate?->slots->contains('key', $slot)) {
                throw ActionRefused::because(__('Choose a slot on this site’s template.'), 'slot_not_found', 404);
            }

            $previous = $site->getMedia(PropertyBookingSite::IMAGES)->filter(fn ($image): bool => $image->getCustomProperty('slot') === $slot);

            if ($file !== null) {
                $site->addMedia($file)->usingFileName(Str::uuid().'.'.$file->guessExtension())
                    ->withCustomProperties(['slot' => $slot])->toMediaCollection(PropertyBookingSite::IMAGES);
            } else {
                $image = $property->getMedia(Property::PHOTOS)->firstWhere('id', $mediaId);

                if ($image === null) {
                    throw ActionRefused::because(__('Choose a photo from this property’s album.'), 'photo_not_found', 404);
                }

                $copied = $image->copy($site, PropertyBookingSite::IMAGES);
                $copied->setCustomProperty('slot', $slot)->save();
            }

            DB::afterCommit(static function () use ($previous): void {
                foreach ($previous as $image) {
                    $image->delete();
                }
            });
        });
    }
}
