<?php

declare(strict_types=1);

namespace App\Http\Requests\Commissions;

use App\Data\Commissions\CommissionBookingFilters;
use App\Enums\Commissions\CommissionPeriod;
use App\Enums\Commissions\CommissionService;
use App\Models\Property\Property;
use App\Services\Commissions\PayoutCycle;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class CommissionBookingsRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $rules = [
            'filter' => ['sometimes', 'array'],
            'filter.period' => ['nullable', Rule::enum(CommissionPeriod::class)],
            'filter.date' => ['nullable', 'date_format:Y-m-d'],
            'filter.service' => ['nullable', Rule::enum(CommissionService::class)],
            'filter.search' => ['nullable', 'string', 'max:100'],
        ];

        if (! $this->route('property') instanceof Property) {
            $rules['filter.property'] = ['nullable', 'integer', 'min:1'];
        }

        return $rules;
    }

    public function filters(PayoutCycle $cycle, ?Property $property = null): CommissionBookingFilters
    {
        $period = CommissionPeriod::tryFrom((string) $this->validated('filter.period')) ?? CommissionPeriod::Month;
        $inputDate = $this->validated('filter.date');
        $date = $inputDate === null ? $cycle->today() : CarbonImmutable::parse($inputDate, PayoutCycle::TIME_ZONE);
        [$from, $to] = $period->range($date);
        $propertyId = $this->validated('filter.property');

        return new CommissionBookingFilters(
            $period,
            $date->toDateString(),
            $from->toDateString(),
            $to->toDateString(),
            $property !== null ? $property->id : ($propertyId === null ? null : (int) $propertyId),
            CommissionService::tryFrom((string) $this->validated('filter.service')),
            $this->validated('filter.search'),
        );
    }
}
