<?php

declare(strict_types=1);

namespace App\Http\Resources\Booking;

use App\Services\BookingEngine\BookingCalendarDay;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class BookingCalendarDayResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var BookingCalendarDay $day */
        $day = $this->resource;

        return ['date' => $day->date, 'lowest_price' => $day->lowestPrice, 'closed' => $day->closed];
    }
}
