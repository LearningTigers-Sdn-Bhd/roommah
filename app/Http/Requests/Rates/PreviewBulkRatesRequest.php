<?php

declare(strict_types=1);

namespace App\Http\Requests\Rates;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Date;
use Illuminate\Validation\Validator;

final class PreviewBulkRatesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return list<\Closure> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if (! $validator->errors()->isEmpty()) {
                return;
            }
            if (Date::parse($this->input('from'))->diffInDays($this->input('to')) >= SaveRatesRequest::MAX_DAYS) {
                $validator->errors()->add('to', 'Select at most 731 days.');
            }
        }];
    }

    /** @return array<string,list<string>> */
    public function rules(): array
    {
        $money = ['string', 'regex:/^\\d{1,10}(?:\\.\\d{1,2})?$/D'];

        return [
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'mode' => ['required', 'in:load,saved,amount,percent,hours'],
            'direction' => ['required_unless:mode,load,saved', 'in:more,less'],
            'value' => ['required_unless:mode,load,saved', ...$money],
            'first' => ['required_if:mode,hours', ...$money],
            'cap' => ['nullable', ...$money],
            'unit' => ['required_if:mode,hours', 'in:amount,percent'],
            'start' => ['required_if:mode,hours', 'integer', 'between:1,24'],
            'end' => ['required_if:mode,hours', 'integer', 'between:1,24', 'gte:start'],
        ];
    }
}
