<?php

declare(strict_types=1);

namespace App\Http\Requests\Portal;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Stay dates and lines. The company is never sent.
 */
class PortalQuoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'arrival_date' => ['required', 'date_format:Y-m-d'],
            'departure_date' => ['required', 'date_format:Y-m-d', 'after:arrival_date'],
            'lines' => ['required', 'array', 'min:1', 'max:20'],
            'lines.*.room_type_id' => ['required', 'integer', 'min:1', 'max:9223372036854775807'],
            'lines.*.rate_plan_id' => ['required', 'integer', 'min:1', 'max:9223372036854775807'],
            'lines.*.adults' => ['required', 'integer', 'min:1', 'max:50'],
            'lines.*.beds' => ['nullable', 'integer', 'min:1', 'max:50'],
            'lines.*.child_ages' => ['nullable', 'array', 'max:20'],
            'lines.*.child_ages.*' => ['integer', 'min:0', 'max:17'],
        ];
    }

    public function arrival(): CarbonImmutable
    {
        return CarbonImmutable::parse((string) $this->validated('arrival_date'));
    }

    public function departure(): CarbonImmutable
    {
        return CarbonImmutable::parse((string) $this->validated('departure_date'));
    }

    /**
     * @return list<array{room_type_id: int, rate_plan_id: int, adults: int, child_ages: list<int>, beds: int}>
     */
    public function lines(): array
    {
        return array_values(array_map(static fn (array $line): array => [
            'room_type_id' => (int) $line['room_type_id'],
            'rate_plan_id' => (int) $line['rate_plan_id'],
            'adults' => (int) $line['adults'],
            'child_ages' => array_values(array_map(intval(...), $line['child_ages'] ?? [])),
            'beds' => (int) ($line['beds'] ?? 1),
        ], $this->validated('lines')));
    }
}
