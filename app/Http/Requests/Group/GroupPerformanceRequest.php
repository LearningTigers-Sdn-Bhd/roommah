<?php

declare(strict_types=1);

namespace App\Http\Requests\Group;

use App\Data\Reports\ReportFilters;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

final class GroupPerformanceRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'from' => ['required_with:to', 'nullable', 'date_format:Y-m-d'],
            'to' => ['required_with:from', 'nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'start_month' => ['nullable', 'date_format:Y-m'],
            'months' => ['nullable', 'integer', 'between:1,24'],
        ];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [static function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $data = $validator->validated();
            if (isset($data['from'], $data['to']) && CarbonImmutable::parse($data['from'])->diffInDays($data['to']) >= 366) {
                $validator->errors()->add('to', __('Choose a period of at most 366 days.'));
            }
        }];
    }

    public function period(bool $monthly): ReportFilters
    {
        if ($monthly) {
            $month = CarbonImmutable::createFromFormat('!Y-m', (string) ($this->validated('start_month') ?? now()->format('Y-m')));
            $start = $month instanceof CarbonImmutable ? $month : now()->startOfMonth();
            $end = $start->addMonths((int) ($this->validated('months') ?? 6) - 1)->endOfMonth();

            return new ReportFilters($start->toDateString(), $end->toDateString());
        }

        return new ReportFilters(
            (string) ($this->validated('from') ?? now()->startOfMonth()->toDateString()),
            (string) ($this->validated('to') ?? now()->endOfMonth()->toDateString()),
        );
    }
}
