<?php

declare(strict_types=1);

namespace App\Http\Requests\Group;

use App\Enums\Reservations\ReservationStatus;
use App\Enums\Reservations\ReservationViewRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class GroupBookingsRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'property' => ['nullable', 'string', 'max:16'],
            'search' => ['nullable', 'string', 'max:100'],
            'rule' => ['nullable', Rule::enum(ReservationViewRule::class)],
            'status' => ['nullable', Rule::enum(ReservationStatus::class)],
            'from' => ['required_with:to', 'nullable', 'date_format:Y-m-d'],
            'to' => ['required_with:from', 'nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ];
    }
}
