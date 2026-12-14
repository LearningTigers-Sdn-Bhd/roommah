<?php

declare(strict_types=1);

namespace App\Http\Requests\Facilities;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

final class FacilityTimelineRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'from' => ['nullable', 'required_with:to', 'date_format:Y-m-d', 'not_regex:/^0000-/'],
            'to' => ['nullable', 'date_format:Y-m-d', 'not_regex:/^0000-/', 'after_or_equal:from'],
        ];
    }

    /** @return array{CarbonImmutable, CarbonImmutable} */
    public function window(CarbonImmutable $today): array
    {
        $from = $this->validated('from');
        $to = $this->validated('to');
        $start = is_string($from) ? CarbonImmutable::parse($from)->startOfDay() : $today;
        $end = is_string($to) ? CarbonImmutable::parse($to)->startOfDay() : $start->addDays(13);
        $limit = $start->addDays(29);

        return [$start, $end->min($limit)];
    }
}
