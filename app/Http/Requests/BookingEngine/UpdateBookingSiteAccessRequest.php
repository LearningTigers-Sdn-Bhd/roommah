<?php

declare(strict_types=1);

namespace App\Http\Requests\BookingEngine;

use Closure;
use Illuminate\Foundation\Http\FormRequest;

final class UpdateBookingSiteAccessRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'urls' => ['present', 'array', 'list', 'max:10'],
            'urls.*' => ['bail', 'required', 'string', 'max:500', 'distinct:strict', 'url:https', $this->approvedAddress(...)],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['urls.*' => __('return URL')];
    }

    private function approvedAddress(string $attribute, string $value, Closure $fail): void
    {
        $parts = parse_url($value);
        parse_str($parts['query'] ?? '', $query);

        if ($parts === false || ($parts['scheme'] ?? null) !== 'https' || isset($parts['fragment'])
            || isset($parts['user']) || isset($parts['pass']) || str_contains($value, '\\')
            || array_key_exists('hold', $query) || array_key_exists('payment', $query)) {
            $fail(__('Enter a full HTTPS address without credentials, a fragment or reserved payment parameters.'));
        }
    }
}
