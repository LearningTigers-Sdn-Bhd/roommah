<?php

declare(strict_types=1);

namespace App\Http\Requests\Owners;

use App\Enums\Owners\CostAllocation;
use App\Enums\Owners\CostRecurrence;
use App\Enums\Owners\CostScope;
use App\Enums\Owners\PropertyCostCategory;
use App\Models\Property\Property;
use App\Support\Input;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class PropertyCostRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => Input::text($this->input('name')),
            'notes' => Input::optionalText($this->input('notes')),
        ]);
    }

    /**
     * Months arrive as `YYYY-MM`. A cost always covers whole months.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $property = $this->route('property');

        return [
            'name' => ['required', 'string', 'max:120'],
            'category' => ['required', Rule::enum(PropertyCostCategory::class)],
            'amount' => ['required', 'string', 'regex:/\A[0-9]{1,10}(?:\.[0-9]{1,2})?\z/', 'not_regex:/\A0+(?:\.0+)?\z/'],
            'recurrence' => ['required', Rule::enum(CostRecurrence::class)],
            'starts_on' => ['required', 'date_format:Y-m', 'regex:/\A20[0-9]{2}-/'],
            'ends_on' => ['nullable', 'date_format:Y-m', 'regex:/\A20[0-9]{2}-/', 'prohibited_unless:recurrence,monthly', 'after_or_equal:starts_on'],
            'scope' => ['required', Rule::enum(CostScope::class)],
            'room_ids' => ['required_if:scope,chosen_units', 'prohibited_if:scope,all_units', 'array', 'list'],
            'room_ids.*' => ['bail', 'required', 'integer', 'min:1', 'distinct', Rule::exists('rooms', 'id')->where('property_id', $property instanceof Property ? $property->id : 0)],
            'allocation' => ['required', Rule::enum(CostAllocation::class)],
            'notes' => ['nullable', 'string', 'max:300'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'amount.regex' => __('Enter a positive amount with up to 10 whole digits and 2 decimal places.'),
            'amount.not_regex' => __('Enter an amount greater than zero.'),
            'room_ids.*.exists' => __('Choose units from this property.'),
            'room_ids.*.distinct' => __('Each unit can be chosen once.'),
            'ends_on.after_or_equal' => __('The last month must be on or after the first month.'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function details(): array
    {
        $validated = $this->validated();
        $endsOn = $validated['ends_on'] ?? null;

        return [
            'name' => $validated['name'],
            'category' => $validated['category'],
            'amount' => $validated['amount'],
            'recurrence' => $validated['recurrence'],
            'starts_on' => CarbonImmutable::createFromFormat('!Y-m', $validated['starts_on'])->toDateString(),
            'ends_on' => is_string($endsOn) ? CarbonImmutable::createFromFormat('!Y-m', $endsOn)->endOfMonth()->startOfDay()->toDateString() : null,
            'scope' => $validated['scope'],
            'allocation' => $validated['allocation'],
            'notes' => $validated['notes'] ?? null,
        ];
    }

    /**
     * @return list<int>
     */
    public function roomIds(): array
    {
        return array_values(array_map(intval(...), (array) ($this->validated()['room_ids'] ?? [])));
    }
}
