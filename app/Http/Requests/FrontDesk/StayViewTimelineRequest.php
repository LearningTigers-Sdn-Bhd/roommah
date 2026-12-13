<?php

declare(strict_types=1);

namespace App\Http\Requests\FrontDesk;

use App\Enums\FrontDesk\StayViewGrouping;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validates Timeline View date window (default 14 days, max 30 days) and optional filter query parameters.
 */
final class StayViewTimelineRequest extends FormRequest
{
    public const int DEFAULT_DAYS = 14;

    public const int MAX_DAYS = 30;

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
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'group_by' => ['nullable', 'string', Rule::in(array_map(static fn (StayViewGrouping $g): string => $g->value, StayViewGrouping::cases()))],
            'search' => ['nullable', 'string', 'max:100'],
        ];
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function window(CarbonImmutable $defaultFrom): array
    {
        $fromRaw = $this->validated('from');
        $toRaw = $this->validated('to');

        $from = is_string($fromRaw) ? CarbonImmutable::parse($fromRaw)->startOfDay() : $defaultFrom->startOfDay();
        $to = is_string($toRaw) ? CarbonImmutable::parse($toRaw)->startOfDay() : $from->addDays(self::DEFAULT_DAYS - 1);

        if ($from->diffInDays($to) >= self::MAX_DAYS) {
            $to = $from->addDays(self::MAX_DAYS - 1);
        }

        return [$from, $to];
    }
}
