<?php

declare(strict_types=1);

namespace App\Http\Requests\BookingEngine;

use App\Data\BookingEngine\NewBookingHoldData;
use App\Data\BookingEngine\NewBookingHoldLineData;
use App\Models\Property\Property;
use App\Services\Guests\CountryOptions;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Propaganistas\LaravelPhone\PhoneNumber;
use Propaganistas\LaravelPhone\Rules\Phone;

/**
 * A guest's checkout details for one hold. The total is only what the guest saw; the hold prices again.
 */
final class StoreBookingHoldRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $phoneRegion = $this->phoneRegion();
        $countryCodes = (new CountryOptions)->codes();

        return [
            'arrival' => ['required', 'date_format:Y-m-d'],
            'departure' => ['required', 'date_format:Y-m-d', 'after:arrival'],
            'total' => ['required', 'string', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'guest.name' => ['required', 'string', 'max:150'],
            'guest.email' => ['required', 'email', 'max:254'],
            'guest.phone' => ['bail', 'required', 'string', 'max:30', (new Phone)->country($phoneRegion)->international()],
            'guest.nationality' => ['bail', 'required', 'string', 'size:2', 'alpha:ascii', static function (string $attribute, mixed $value, \Closure $fail) use ($countryCodes): void {
                if (! is_string($value) || ! in_array(mb_strtoupper($value), $countryCodes, true)) {
                    $fail(__('Choose a valid country code.'));
                }
            }],
            'special_requests' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'lines' => ['required', 'array', 'list', 'min:1', 'max:50'],
            'lines.*.room_type_id' => ['required', 'integer', 'min:1', 'max:'.PHP_INT_MAX],
            'lines.*.rate_plan_id' => ['required', 'integer', 'min:1', 'max:'.PHP_INT_MAX],
            'lines.*.adults' => ['required', 'integer', 'min:1', 'max:50'],
            'lines.*.child_ages' => ['sometimes', 'array', 'list', 'max:20'],
            'lines.*.child_ages.*' => ['integer', 'min:0', 'max:17'],
        ];
    }

    public function holdData(?string $guestIp): NewBookingHoldData
    {
        /** @var list<array{room_type_id: int, rate_plan_id: int, adults: int, child_ages?: list<int>}> $rows */
        $rows = $this->validated('lines');
        $guest = $this->validated('guest');

        return new NewBookingHoldData(
            arrival: CarbonImmutable::parse($this->validated('arrival'))->startOfDay(),
            departure: CarbonImmutable::parse($this->validated('departure'))->startOfDay(),
            total: $this->validated('total'),
            guestName: (string) ($guest['name'] ?? ''),
            guestEmail: mb_strtolower((string) ($guest['email'] ?? '')),
            guestPhone: (new PhoneNumber((string) ($guest['phone'] ?? ''), $this->phoneRegion()))->formatE164(),
            guestNationality: mb_strtoupper((string) ($guest['nationality'] ?? '')),
            lines: array_map(static fn (array $row): NewBookingHoldLineData => new NewBookingHoldLineData(
                roomTypeId: (int) $row['room_type_id'],
                ratePlanId: (int) $row['rate_plan_id'],
                adults: (int) $row['adults'],
                childAges: array_map(intval(...), $row['child_ages'] ?? []),
            ), $rows),
            specialRequests: $this->validated('special_requests'),
            guestIp: $guestIp,
        );
    }

    private function phoneRegion(): string
    {
        $property = $this->attributes->get('booking_property');

        return $property instanceof Property && $property->country_code !== '' ? $property->country_code : 'MY';
    }
}
