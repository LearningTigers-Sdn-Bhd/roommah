<?php

declare(strict_types=1);

namespace App\Http\Requests\Staff;

use App\Actions\Staff\BulkInviteStaff;
use Illuminate\Foundation\Http\FormRequest;

final class BulkInviteStaffRequest extends FormRequest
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
            'rows' => ['required', 'array', 'min:1', 'max:'.BulkInviteStaff::MAX_ROWS],
            'rows.*.email' => ['required', 'email', 'max:255'],
            'rows.*.role_id' => ['required', 'integer'],
        ];
    }
}
