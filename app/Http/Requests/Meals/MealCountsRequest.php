<?php

declare(strict_types=1);

namespace App\Http\Requests\Meals;

use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

final class MealCountsRequest extends FormRequest
{
    /** The longest range one page may read. */
    public const int MAX_DAYS = 31;

    /** The `can:reports.view` route middleware authorizes this request. */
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
        ];
    }

    /**
     * @return list<Closure(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $from = $this->validated('from') ?? null;
                $to = $this->validated('to') ?? null;

                if ($validator->errors()->isEmpty() && is_string($from) && is_string($to)
                    && $this->parse($from)->addDays(self::MAX_DAYS - 1)->lt($this->parse($to))) {
                    $validator->errors()->add('to', __('Choose at most :days days.', ['days' => self::MAX_DAYS]));
                }
            },
        ];
    }

    public function fromDate(CarbonImmutable $default): CarbonImmutable
    {
        $from = $this->validated('from');

        return is_string($from) ? $this->parse($from) : $default;
    }

    public function toDate(CarbonImmutable $from): CarbonImmutable
    {
        $to = $this->validated('to');

        return is_string($to) ? $this->parse($to) : $from;
    }

    private function parse(string $date): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', $date);
    }
}
