<?php

declare(strict_types=1);

namespace App\Http\Requests\BookingEngine;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Adds a place (name, spot, map link) or edits one, when the route has a place.
 */
final class AdminNearbyPlaceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isPlatformAdmin() === true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        // An edit may send only the name. What it does send follows the same rules.
        $spot = $this->route('nearbyPlace') !== null ? ['sometimes', 'required'] : ['required'];

        return [
            'name' => ['required', 'string', 'max:255'],
            'latitude' => [...$spot, 'numeric', 'between:-90,90'],
            'longitude' => [...$spot, 'numeric', 'between:-180,180'],
            'google_maps_url' => [...$spot, 'url:https', 'max:2048'],
        ];
    }

    /** @return array{name: string, latitude?: string, longitude?: string, google_maps_url?: string} */
    public function changes(): array
    {
        $changes = ['name' => (string) $this->validated('name')];

        foreach (['latitude', 'longitude', 'google_maps_url'] as $field) {
            if ($this->validated($field) !== null) {
                $changes[$field] = (string) $this->validated($field);
            }
        }

        return $changes;
    }
}
