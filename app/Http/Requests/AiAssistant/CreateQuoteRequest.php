<?php

declare(strict_types=1);

namespace App\Http\Requests\AiAssistant;

use App\Data\BookingEngine\NewBookingHoldLineData;
use App\Http\Requests\SelfCheckIn\GuestRegistrationRequest;
use Carbon\CarbonImmutable;

final class CreateQuoteRequest extends GuestRegistrationRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'arrival' => ['required', 'date_format:Y-m-d'],
            'departure' => ['required', 'date_format:Y-m-d', 'after:arrival'],
            'room_type_id' => ['required', 'integer', 'min:1', 'max:'.PHP_INT_MAX],
            'rate_plan_id' => ['required', 'integer', 'min:1', 'max:'.PHP_INT_MAX],
            'adults' => ['required', 'integer', 'min:1', 'max:20'],
            'child_ages' => ['sometimes', 'array', 'list', 'max:20'],
            'child_ages.*' => ['required', 'integer', 'min:0', 'max:17'],
        ];
    }

    public function arrival(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->validated('arrival'), 'UTC');
    }

    public function departure(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->validated('departure'), 'UTC');
    }

    public function line(): NewBookingHoldLineData
    {
        return new NewBookingHoldLineData((int) $this->validated('room_type_id'), (int) $this->validated('rate_plan_id'),
            (int) $this->validated('adults'), array_values(array_map(intval(...), (array) $this->validated('child_ages', []))));
    }
}
