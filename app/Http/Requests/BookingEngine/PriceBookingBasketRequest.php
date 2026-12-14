<?php

declare(strict_types=1);

namespace App\Http\Requests\BookingEngine;

use App\Data\BookingEngine\NewBookingHoldLineData;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The rooms a guest chose, priced before a hold.
 */
final class PriceBookingBasketRequest extends FormRequest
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
        return [
            'arrival' => ['required', 'date_format:Y-m-d'],
            'departure' => ['required', 'date_format:Y-m-d', 'after:arrival'],
            'nationality' => ['sometimes', 'nullable', 'string', 'size:2', 'alpha:ascii'],
            'lines' => ['required', 'array', 'list', 'min:1', 'max:50'],
            'lines.*.room_type_id' => ['required', 'integer', 'min:1', 'max:'.PHP_INT_MAX],
            'lines.*.rate_plan_id' => ['required', 'integer', 'min:1', 'max:'.PHP_INT_MAX],
            'lines.*.adults' => ['required', 'integer', 'min:1', 'max:50'],
            'lines.*.child_ages' => ['sometimes', 'array', 'list', 'max:20'],
            'lines.*.child_ages.*' => ['integer', 'min:0', 'max:17'],
        ];
    }

    public function arrival(): CarbonImmutable
    {
        return CarbonImmutable::parse((string) $this->validated('arrival'))->startOfDay();
    }

    public function departure(): CarbonImmutable
    {
        return CarbonImmutable::parse((string) $this->validated('departure'))->startOfDay();
    }

    public function nationality(): ?string
    {
        $value = $this->validated('nationality');

        return is_string($value) && $value !== '' ? mb_strtoupper($value) : null;
    }

    /**
     * @return list<NewBookingHoldLineData>
     */
    public function lines(): array
    {
        /** @var list<array{room_type_id: int, rate_plan_id: int, adults: int, child_ages?: list<int>}> $rows */
        $rows = (array) $this->validated('lines', []);

        return array_map(static fn (array $row): NewBookingHoldLineData => new NewBookingHoldLineData(
            roomTypeId: (int) $row['room_type_id'],
            ratePlanId: (int) $row['rate_plan_id'],
            adults: (int) $row['adults'],
            childAges: array_map(intval(...), $row['child_ages'] ?? []),
        ), $rows);
    }
}
