<?php

declare(strict_types=1);

namespace App\Http\Requests\Reservations;

use Illuminate\Foundation\Http\FormRequest;

final class PrintFolioVoucherRequest extends FormRequest
{
    public const int MAX_ROWS = 100;

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'lines' => ['required_without:scheduled', 'array', 'list', 'max:100'],
            'lines.*' => ['required', 'integer', 'min:1', 'distinct'],
            'scheduled' => ['required_without:lines', 'array', 'list', 'max:100'],
            'scheduled.*' => ['required', 'string', 'max:255', 'distinct'],
        ];
    }
}
