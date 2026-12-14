<?php

declare(strict_types=1);

namespace App\Http\Resources\Booking;

use App\Enums\BookingEngine\BookingHoldStatus;
use App\Models\BookingEngine\BookingHold;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin BookingHold
 */
final class BookingHoldResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var BookingHold $hold */
        $hold = $this->resource;

        return [
            'token' => $hold->token,
            'status' => $hold->status->value,
            'expires_at' => $hold->expires_at->toIso8601String(),
            'arrival' => $hold->arrival_date->toDateString(),
            'departure' => $hold->departure_date->toDateString(),
            'online_total' => (string) $hold->total_amount,
            'currency' => $hold->property->settings->currency,
            'booking_token' => $hold->status === BookingHoldStatus::Confirmed ? $hold->token : null,
        ];
    }
}
