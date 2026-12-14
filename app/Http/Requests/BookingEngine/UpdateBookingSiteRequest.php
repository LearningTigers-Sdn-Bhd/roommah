<?php

declare(strict_types=1);

namespace App\Http\Requests\BookingEngine;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateBookingSiteRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'slug' => ['sometimes', 'required', 'string', 'regex:/\A[a-z0-9-]{3,50}\z/', Rule::unique('properties')->ignore($this->route('property'))],
            'site_template_id' => ['sometimes', 'required', 'integer', 'min:1', 'max:'.PHP_INT_MAX],
            'main_color' => ['sometimes', 'nullable', 'string', 'regex:/\A#[a-fA-F0-9]{6}\z/'],
            'seo_title' => ['sometimes', 'nullable', 'string', 'max:255'],
            'seo_description' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }
}
