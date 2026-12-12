<?php

declare(strict_types=1);

namespace App\Http\Requests\Reservations;

use App\Enums\Reservations\RemarkKind;
use Illuminate\Foundation\Http\FormRequest;

final class UpdateReservationRemarksRequest extends FormRequest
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
        $rules = ['remarks' => ['required', 'array']];

        foreach (RemarkKind::cases() as $kind) {
            $rules['remarks.'.$kind->value] = ['nullable', 'string', 'max:2000'];
        }

        return $rules;
    }
}
