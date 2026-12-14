<?php

declare(strict_types=1);

namespace App\Actions\BookingEngine;

use App\Enums\BookingEngine\BookingEngineMode;
use App\Enums\BookingEngine\SiteTemplateType;
use App\Exceptions\ActionRefused;
use App\Models\BookingEngine\PropertyBookingSite;
use App\Models\BookingEngine\SiteTemplate;
use App\Models\Property\Property;
use Illuminate\Support\Facades\DB;

final class UpdateBookingSite
{
    /** @param array<string, mixed> $data */
    public function __invoke(Property $property, array $data): void
    {
        DB::transaction(function () use ($property, $data): void {
            $locked = Property::query()->lockForUpdate()->findOrFail($property->id);
            $site = PropertyBookingSite::query()->where('property_id', $locked->id)->lockForUpdate()->first();
            $site ??= new PropertyBookingSite(['mode' => BookingEngineMode::Microsite]);
            $site->property()->associate($locked);

            if (isset($data['slug']) && $data['slug'] !== $locked->slug) {
                if ($site->isPublished()) {
                    throw ActionRefused::because(__('A published site address cannot be changed here. Contact support.'));
                }

                $locked->forceFill(['slug' => $data['slug']])->save();
            }

            if ($site->mode === BookingEngineMode::Microsite) {
                $this->design($site, $data);
            }

            $site->save();
            activity()->performedOn($locked)->log('booking-website.settings-updated');
        });
    }

    /** @param array<string, mixed> $data */
    private function design(PropertyBookingSite $site, array $data): void
    {
        $id = isset($data['site_template_id']) ? (int) $data['site_template_id'] : $site->site_template_id;
        $template = $id === null ? null : SiteTemplate::query()
            ->where(fn ($query) => $query->where('type', SiteTemplateType::Standard)->orWhere('property_id', $site->property_id))
            ->when($id !== $site->site_template_id, fn ($query) => $query->available())
            ->find($id);

        if ($id !== null && $template === null) {
            throw ActionRefused::because(__('Choose a template available to this property.'), 'template_not_available', 404);
        }

        $site->fill(array_intersect_key($data, array_flip(['seo_title', 'seo_description'])));
        $site->site_template_id = $template?->id;
        $site->main_color = $template?->allows_main_color ? (array_key_exists('main_color', $data) ? $data['main_color'] : $site->main_color) : null;
    }
}
