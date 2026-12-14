<?php

declare(strict_types=1);

namespace App\Http\Requests\Reports;

use App\Data\Reports\ReportFilters;
use App\Enums\Reports\GuestListTab;
use App\Enums\Reports\ReportGroup;
use App\Enums\Reports\ReportKey;
use App\Models\Property\Property;
use App\Services\BusinessDates\PropertyBusinessDate;
use App\Services\Reports\ReportDefinition;
use App\Services\Reports\ReportRegistry;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Date;
use Illuminate\Validation\Rule;
use LogicException;

/**
 * The dates of a report page, its exports and its layout preview: `from` and `to` in the URL, both included. A missing
 * date falls back to the other, and with neither the report opens on the open business date. A report of one date
 * (`maxRangeDays()` is null) takes a single `date` instead. The range may not be longer than the report allows, and
 * `group` must be one of the report's groupings.
 */
class ReportFiltersRequest extends FormRequest
{
    /**
     * The `reports.view` route middleware authorizes this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $groups = $this->definition()->groups();

        return [
            ...($this->definition()->maxRangeDays() === null
                ? ['date' => ['nullable', 'date_format:Y-m-d']]
                : ['from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d']]),
            ...($groups === [] ? [] : ['group' => ['nullable', Rule::in(array_map(static fn (ReportGroup $group): string => $group->value, $groups))]]),
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $filters = $this->filters();
            $days = Date::parse($filters->from)->diffInDays(Date::parse($filters->to), false);
            $longest = $this->definition()->maxRangeDays();

            if ($days < 0) {
                $validator->errors()->add('to', __('The end date must be on or after the start date.'));
            } elseif ($longest !== null && $days + 1 > $longest) {
                $validator->errors()->add('to', __('Pick at most :days days.', ['days' => $longest]));
            }
        }];
    }

    public function reportKey(): ReportKey
    {
        $report = $this->route('report');

        if ($report instanceof ReportKey) {
            return $report;
        }

        if ($this->routeIs('reports.guest-list')) {
            return GuestListTab::fromQuery($this->query('tab'))->reportKey();
        }

        $key = ReportKey::tryFrom((string) $report);

        if ($key === null) {
            throw new LogicException('The report route parameter is not a known report.');
        }

        return $key;
    }

    public function definition(): ReportDefinition
    {
        return app(ReportRegistry::class)->definition($this->reportKey());
    }

    public function property(): Property
    {
        $property = $this->route('property');

        if (! $property instanceof Property) {
            throw new LogicException('The property route binding is missing.');
        }

        return $property;
    }

    public function businessDate(): string
    {
        return app(PropertyBusinessDate::class)->date($this->property())->toDateString();
    }

    public function filters(): ReportFilters
    {
        $group = $this->definition()->groups() === []
            ? null
            : ReportGroup::tryFrom((string) $this->input('group', ''));

        if ($this->definition()->maxRangeDays() === null) {
            $date = $this->input('date');
            $date = is_string($date) && $date !== '' ? $date : $this->businessDate();

            return new ReportFilters(from: $date, to: $date, group: $group);
        }

        $from = $this->stringInput('from') ?? $this->stringInput('to') ?? $this->businessDate();
        $to = $this->stringInput('to') ?? $from;

        return new ReportFilters(from: $from, to: $to, group: $group);
    }

    private function stringInput(string $key): ?string
    {
        $value = $this->input($key);

        return is_string($value) && $value !== '' ? $value : null;
    }
}
