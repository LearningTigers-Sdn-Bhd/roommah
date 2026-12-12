<?php

declare(strict_types=1);

namespace App\Http\Requests\Rates;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Date;

final class RateCalendarRequest extends FormRequest
{
    public const int MAX_DAYS = 62;

    public const int DEFAULT_DAYS = 14;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'from' => ['nullable', 'required_with:to', 'string', 'date_format:Y-m-d'],
            'to' => [
                'bail', 'nullable', 'string', 'date_format:Y-m-d',
                function (string $attribute, mixed $value, Closure $fail): void {
                    $from = $this->input('from');

                    if (! is_string($value) || ! is_string($from) || ! Date::hasFormat($from, 'Y-m-d')) {
                        return;
                    }

                    $days = Date::parse($from)->startOfDay()->diffInDays(Date::parse($value)->startOfDay(), false);

                    if ($days < 0) {
                        $fail(__('The end date must be on or after the start date.'));
                    } elseif ($days + 1 > self::MAX_DAYS) {
                        $fail(__('Pick at most :days days.', ['days' => self::MAX_DAYS]));
                    }
                },
            ],
        ];
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function range(CarbonInterface $today): array
    {
        $from = $this->validated('from');
        $to = $this->validated('to');
        $tz = $today->getTimezone();

        $first = is_string($from)
            ? CarbonImmutable::createFromFormat('!Y-m-d', $from, $tz)
            : $today->toImmutable()->startOfDay();
        $last = is_string($to)
            ? CarbonImmutable::createFromFormat('!Y-m-d', $to, $tz)
            : $first->addDays(self::DEFAULT_DAYS - 1);

        return [$first, $last];
    }
}
