<?php

declare(strict_types=1);

namespace App\Http\Requests\BookingEngine;

use Illuminate\Foundation\Http\FormRequest;

final class StoreBookingSiteImageRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'image' => ['required_without:media_id', 'prohibits:media_id', 'file', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
            'media_id' => ['required_without:image', 'prohibits:image', 'integer', 'min:1', 'max:'.PHP_INT_MAX],
        ];
    }
}
