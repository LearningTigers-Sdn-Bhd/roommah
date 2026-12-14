<?php

declare(strict_types=1);

namespace App\Http\Requests\Property;

use App\Enums\Property\Locale;
use App\Enums\Property\MissedArrivalPolicy;
use App\Enums\Property\OverdueDeparturePolicy;
use App\Enums\Property\WeekendNights;
use App\Support\IsoCodes;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdatePropertySettingsRequest extends FormRequest
{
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
            'currency' => ['sometimes', 'string', 'size:3', 'alpha', static function (string $attribute, mixed $value, Closure $fail): void {
                if (is_string($value) && ! IsoCodes::isCurrency($value)) {
                    $fail(__('Choose a valid currency.'));
                }
            }],
            'time_zone' => ['sometimes', 'string', 'timezone:all'],
            'default_locale' => ['sometimes', 'string', Rule::enum(Locale::class)],
            'check_in_time' => ['sometimes', 'date_format:H:i'],
            'check_out_time' => ['sometimes', 'date_format:H:i'],
            'arrival_grace_minutes' => ['sometimes', 'integer', 'min:0', 'max:720'],
            'auto_assign_rooms' => ['sometimes', 'boolean'],
            'auto_audit_enabled' => ['sometimes', 'boolean'],
            'audit_time' => ['sometimes', 'string', 'date_format:H:i'],
            'missed_arrival_policy' => ['sometimes', 'string', Rule::enum(MissedArrivalPolicy::class)],
            'overdue_departure_policy' => ['sometimes', 'string', Rule::enum(OverdueDeparturePolicy::class)],
            'weekend_nights' => ['sometimes', 'string', Rule::enum(WeekendNights::class)],
            'allow_support_access' => ['sometimes', 'boolean'],
            'id_document_retention_days' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:3650'],
        ];
    }
}
