<?php

declare(strict_types=1);

namespace App\Http\Requests\FrontDesk;

use App\Enums\Staff\PermissionEnum;
use App\Models\Property\Property;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class MoveUnitStayRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        /** @var Property $property */
        $property = $this->route('property');

        return [
            'arrival_date' => ['required', 'date_format:Y-m-d'],
            'departure_date' => ['required', 'date_format:Y-m-d'],
            'room_id' => [
                'nullable',
                'required_without:bed_id',
                'prohibits:bed_id',
                'integer',
                Rule::exists('rooms', 'id')->where('property_id', $property->id),
            ],
            'bed_id' => [
                'nullable',
                'required_without:room_id',
                'prohibits:room_id',
                'integer',
                'min:1',
            ],
            'reason' => ['nullable', 'string', 'max:500'],
            'restriction_override_reason' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function arrival(): CarbonImmutable
    {
        return CarbonImmutable::parse((string) $this->validated('arrival_date'))->startOfDay();
    }

    public function departure(): CarbonImmutable
    {
        return CarbonImmutable::parse((string) $this->validated('departure_date'))->startOfDay();
    }

    public function roomId(): ?int
    {
        $id = $this->validated('room_id');

        return is_numeric($id) ? (int) $id : null;
    }

    public function bedId(): ?int
    {
        $id = $this->validated('bed_id');

        return is_numeric($id) ? (int) $id : null;
    }

    public function reason(): ?string
    {
        $val = $this->validated('reason');

        return is_string($val) && trim($val) !== '' ? trim($val) : null;
    }

    public function restrictionOverrideReason(): ?string
    {
        /** @var User $user */
        $user = $this->user();
        $val = $this->validated('restriction_override_reason');

        return is_string($val) && trim($val) !== '' && $user->can(PermissionEnum::RatesOverrideRestrictions->value)
            ? trim($val)
            : null;
    }
}
