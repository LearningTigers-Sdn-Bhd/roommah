<?php

declare(strict_types=1);

namespace App\Http\Requests\Staff;

use App\Enums\Staff\PermissionEnum;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateRolePermissionsRequest extends FormRequest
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
            'roles' => ['required', 'array'],
            'roles.*' => ['present', 'array'],
            'roles.*.*' => ['required', 'string', Rule::enum(PermissionEnum::class)],
        ];
    }
}
