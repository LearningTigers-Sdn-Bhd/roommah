<?php

declare(strict_types=1);

namespace App\Http\Requests\Channels;

use App\Enums\Property\PropertyStatus;
use App\Models\Property\Property;
use Illuminate\Foundation\Http\FormRequest;

final class OtaAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        $property = $this->route('property');

        return $this->expectsJson() && $this->isJson() && $property instanceof Property
            && ($this->routeIs('admin.*') || $property->status === PropertyStatus::Onboarding);
    }

    /** @return array<string,list<string>> */
    public function rules(): array
    {
        $version = $this->route('account') === null ? [] : ['revision' => ['required', 'integer', 'min:1']];
        if (! $this->routeIs('*.ota-accounts.store', '*.ota-accounts.update')) {
            return $version;
        }

        return $version + [
            'channel' => ['required', 'integer'],
            'custom' => ['nullable', 'string', 'max:100'],
            'listing' => ['nullable', 'string', 'max:100'],
            'username' => ['nullable', 'required_with:password', 'string', 'max:255'],
            'password' => ['nullable', 'required_with:username', 'string', 'max:1024'],
            'clear' => ['sometimes', 'boolean'],
        ];
    }
}
