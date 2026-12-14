<?php

declare(strict_types=1);

namespace App\Http\Requests\Reports;

use App\Models\Property\Property;
use App\Services\BusinessDates\PropertyBusinessDate;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Date;
use LogicException;

/**
 * The dates of the Daily report page: `from` and `to` both included, at most 366 days, defaulting to the open business
 * date.
 */
final class DailyReportFiltersRequest extends FormRequest
{
    public const int MAX_RANGE_DAYS = 366;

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
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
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

            $days = Date::parse($this->fromDate())->diffInDays(Date::parse($this->toDate()), false);

            if ($days < 0) {
                $validator->errors()->add('to', __('The end date must be on or after the start date.'));
            } elseif ($days + 1 > self::MAX_RANGE_DAYS) {
                $validator->errors()->add('to', __('Pick at most :days days.', ['days' => self::MAX_RANGE_DAYS]));
            }
        }];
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

    public function fromDate(): string
    {
        $from = $this->input('from');

        return is_string($from) && $from !== '' ? $from : $this->businessDate();
    }

    public function toDate(): ?string
    {
        $to = $this->input('to');

        return is_string($to) && $to !== '' ? $to : null;
    }
}
