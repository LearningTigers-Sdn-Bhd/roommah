<?php

declare(strict_types=1);

namespace App\Http\Requests\Packages;

use Illuminate\Foundation\Http\FormRequest;

final class PackageFeatureRequest extends FormRequest
{
    /** @return array<string,string> */
    public function rules(): array
    {
        return ['active' => 'required|boolean'];
    }
}
