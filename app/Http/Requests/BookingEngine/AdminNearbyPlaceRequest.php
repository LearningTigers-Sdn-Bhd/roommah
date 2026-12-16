<?php

declare(strict_types=1);

namespace App\Http\Requests\BookingEngine;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Adds a place (name, spot, map link) or renames one (name only, when the route has a place).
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
        $rules = ['name' => ['required', 'string', 'max:255']];

        if ($this->route('nearbyPlace') !== null) {
            return $rules;
        }

        return $rules + [
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'google_maps_url' => ['required', 'url:https', 'max:2048'],
        ];
    }
}
