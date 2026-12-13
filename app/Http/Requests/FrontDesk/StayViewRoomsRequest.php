<?php

declare(strict_types=1);

namespace App\Http\Requests\FrontDesk;

use App\Enums\FrontDesk\StayViewGrouping;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validates Room View single-date and grouping query parameters.
 */
final class StayViewRoomsRequest extends FormRequest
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
            'date' => ['nullable', 'date_format:Y-m-d'],
            'group_by' => ['nullable', 'string', Rule::in(array_map(static fn (StayViewGrouping $g): string => $g->value, StayViewGrouping::cases()))],
            'search' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function onDate(CarbonImmutable $defaultDate): CarbonImmutable
    {
        $raw = $this->validated('date');

        return is_string($raw) ? CarbonImmutable::parse($raw)->startOfDay() : $defaultDate->startOfDay();
    }
}
