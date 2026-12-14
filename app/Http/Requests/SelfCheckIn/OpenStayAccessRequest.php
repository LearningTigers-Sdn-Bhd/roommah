<?php

declare(strict_types=1);

namespace App\Http\Requests\SelfCheckIn;

use App\Http\Responses\StayAccessRefusal;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

final class OpenStayAccessRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function validationData(): array
    {
        return $this->getInputSource()->all();
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        if ($this->getInputSource()->has('token')) {
            return [
                'token' => ['bail', 'required', 'string', 'regex:/\A[A-Za-z0-9_-]{43}\z/'],
                'short_code' => ['missing'],
                'email' => ['missing'],
            ];
        }

        return [
            'short_code' => ['bail', 'required', 'string', 'max:12'],
            'email' => ['bail', 'required', 'string', 'email', 'max:254'],
        ];
    }

    protected function failedValidation(Validator $validator): never
    {
        abort(StayAccessRefusal::response());
    }
}
