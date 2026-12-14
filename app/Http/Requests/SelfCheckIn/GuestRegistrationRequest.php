<?php

declare(strict_types=1);

namespace App\Http\Requests\SelfCheckIn;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

abstract class GuestRegistrationRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function validationData(): array
    {
        return array_replace($this->getInputSource()->all(), $this->allFiles());
    }

    protected function failedValidation(Validator $validator): never
    {
        throw new HttpResponseException(response()->json([
            'message' => __('The given data was invalid.'),
            'errors' => $validator->errors(),
        ], 422));
    }
}
