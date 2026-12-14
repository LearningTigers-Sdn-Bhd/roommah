<?php

declare(strict_types=1);

namespace App\Http\Requests\BookingEngine;

use Illuminate\Foundation\Http\FormRequest;

final class UpdateBookingContentRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        $rules = [
            'faqs' => ['sometimes', 'array', 'list', 'max:100'],
            'faqs.*' => ['array:id,topic,question,answer,active'],
            'faqs.*.topic' => ['nullable', 'string', 'max:100'],
            'faqs.*.question' => ['required', 'string', 'max:200'],
            'faqs.*.answer' => ['required', 'string', 'max:1000'],
            'topics' => ['sometimes', 'array', 'list', 'max:100'],
            'topics.*' => ['array:id,title,body,active'],
            'topics.*.title' => ['required', 'string', 'max:100'],
            'topics.*.body' => ['required', 'string', 'max:2000'],
            'nearby_places' => ['sometimes', 'array', 'list', 'max:100'],
            'nearby_places.*' => ['array:id,display_name,description,active'],
            'nearby_places.*.id' => ['required', 'integer', 'min:1', 'max:'.PHP_INT_MAX, 'distinct'],
            'nearby_places.*.display_name' => ['nullable', 'string', 'max:200'],
            'nearby_places.*.description' => ['nullable', 'string', 'max:500'],
            'transport' => ['sometimes', 'array'],
            'transport.airport_transfer_offered' => ['sometimes', 'boolean'],
            'transport.airport_transfer_price' => ['nullable', 'decimal:0,2', 'min:0', 'max:9999999999.99'],
        ];

        foreach (['faqs', 'topics', 'nearby_places'] as $group) {
            $rules["{$group}.*.active"] = ['required', 'boolean'];
        }

        foreach (['faqs', 'topics'] as $group) {
            $rules["{$group}.*.id"] = ['sometimes', 'integer', 'min:1', 'max:'.PHP_INT_MAX, 'distinct'];
        }

        foreach (['airport_distance_km', 'airport_travel_minutes', 'station_distance_km', 'station_travel_minutes', 'city_centre_distance_km', 'city_centre_travel_minutes', 'airport_transfer_lead_hours'] as $field) {
            $rules["transport.{$field}"] = ['nullable', 'integer', 'min:0', 'max:32767'];
        }

        foreach (['directions' => 2000, 'nearest_transit_stop' => 200, 'pickup_point' => 200, 'shuttle_schedule' => 200, 'parking_notes' => 500, 'transport_notes' => 1000] as $field => $limit) {
            $rules["transport.{$field}"] = ['nullable', 'string', 'max:'.$limit];
        }

        return $rules;
    }
}
