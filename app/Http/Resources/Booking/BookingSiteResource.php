<?php

declare(strict_types=1);

namespace App\Http\Resources\Booking;

use App\Models\BookingEngine\PropertyBookingSite;
use App\Models\BookingEngine\SiteTemplateSlot;
use App\Models\Property\Property;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class BookingSiteResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Property $property */
        $property = $this->resource;
        /** @var PropertyBookingSite|null $site */
        $site = $property->getRelation('bookingSite');
        $template = $site?->siteTemplate;

        return [
            'property_code' => $property->code,
            'slug' => $property->slug,
            'name' => $property->name,
            'template' => $template === null ? null : [
                'key' => $template->key,
                'name' => $template->name,
                'allows_main_color' => $template->allows_main_color,
                'slots' => $template->slots->map(static fn (SiteTemplateSlot $slot): array => [
                    'key' => $slot->key,
                    'label' => $slot->label,
                    'required' => $slot->required,
                ])->all(),
            ],
            'images' => $site === null ? [] : $site->getMedia('images')->map(static fn ($media): array => [
                'slot' => (string) $media->getCustomProperty('slot', ''),
                'url' => $media->getUrl(),
            ])->all(),
            'main_color' => $site?->main_color,
            'currency' => $property->settings->currency,
            'seo_title' => $site?->seo_title,
            'seo_description' => $site?->seo_description,
        ];
    }
}
