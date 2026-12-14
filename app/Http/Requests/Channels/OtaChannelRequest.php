<?php

declare(strict_types=1);

namespace App\Http\Requests\Channels;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class OtaChannelRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['name' => trim((string) $this->input('name'))]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => [
                'required',
                'string',
                'max:80',
                'regex:/[A-Za-z0-9]/',
                Rule::unique('ota_channels', 'name')->ignore($this->route('ota')),
            ],
            'channex_code' => ['nullable', 'string', 'max:60'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.regex' => __('Use at least one letter or number.'),
            'name.unique' => __('A channel with this name already exists.'),
        ];
    }

    public function channelName(): string
    {
        return (string) $this->validated('name');
    }

    public function channexCode(): ?string
    {
        $code = $this->validated('channex_code');

        return is_string($code) && trim($code) !== '' ? trim($code) : null;
    }
}
