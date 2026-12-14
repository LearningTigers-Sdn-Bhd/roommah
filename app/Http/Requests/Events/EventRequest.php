<?php

declare(strict_types=1);

namespace App\Http\Requests\Events;

use App\Enums\Companies\CompanyStatus;
use App\Enums\Events\EventStatus;
use App\Enums\Staff\PermissionEnum;
use App\Models\Property\Property;
use App\Services\BusinessDates\PropertyBusinessDate;
use App\Support\Input;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * New event and Edit event. The `can:events.manage` route middleware authorizes it. The payer is one guest or one
 * company (company needs `company.view`); the Action checks that it belongs to the property.
 */
final class EventRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['name' => Input::text($this->input('name')), 'notes' => Input::optionalText($this->input('notes'))]);
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        $isNew = $this->isNew();
        $property = $this->route('property');
        $propertyId = $property instanceof Property ? $property->id : null;

        return [
            'name' => ['required', 'string', 'max:150'],
            'payer_type' => ['required', Rule::in($this->user()?->can(PermissionEnum::CompanyView->value) ? ['guest', 'company'] : ['guest'])],
            'payer_guest_id' => ['exclude_unless:payer_type,guest', 'required', 'integer',
                Rule::exists('guests', 'id')->where('property_id', $propertyId)->whereNull('merged_into_id')->whereNull('anonymized_at')],
            'payer_company_id' => ['exclude_unless:payer_type,company', 'required', 'integer',
                Rule::exists('companies', 'id')->where('property_id', $propertyId)->where('status', CompanyStatus::Active->value)],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'status' => [Rule::excludeIf(! $isNew), 'required', Rule::in([EventStatus::Tentative->value, EventStatus::Confirmed->value])],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'payer_guest_id.required' => __('Choose a guest.'),
            'payer_company_id.required' => __('Choose a company.'),
            'ends_on.after_or_equal' => __('The last day cannot be before the first day.'),
        ];
    }

    /** @return array<int, callable(Validator): void> */
    public function after(): array
    {
        return [fn (Validator $validator) => $this->checkStatus($validator)];
    }

    /**
     * A new event that starts on or before the business date has happened, so it must be Confirmed: a Tentative event
     * never posts, and the night audit would list it as an exception every night.
     */
    private function checkStatus(Validator $validator): void
    {
        $property = $this->route('property');

        if (! $this->isNew() || ! $property instanceof Property || $validator->errors()->hasAny(['starts_on', 'status'])) {
            return;
        }

        if ($this->string('status')->toString() === EventStatus::Tentative->value
            && $this->string('starts_on')->toString() <= app(PropertyBusinessDate::class)->date($property)->toDateString()) {
            $validator->errors()->add('status', __('An event that starts on or before the business date must be Confirmed.'));
        }
    }

    /**
     * The validated fields in the shape `CreateEvent` and `UpdateEvent` take.
     *
     * @return array{name: string, payer_guest_id: ?int, payer_company_id: ?int, starts_on: string, ends_on: string, status: EventStatus, notes: ?string}
     */
    public function eventAttributes(): array
    {
        $validated = $this->validated();
        $byGuest = $validated['payer_type'] === 'guest';

        return [
            'name' => $validated['name'],
            'payer_guest_id' => $byGuest ? (int) $validated['payer_guest_id'] : null,
            'payer_company_id' => $byGuest ? null : (int) $validated['payer_company_id'],
            'starts_on' => $validated['starts_on'],
            'ends_on' => $validated['ends_on'],
            'status' => EventStatus::from($validated['status'] ?? EventStatus::Confirmed->value),
            'notes' => filled($validated['notes'] ?? null) ? trim((string) $validated['notes']) : null,
        ];
    }

    private function isNew(): bool
    {
        return $this->route('event') === null;
    }
}
