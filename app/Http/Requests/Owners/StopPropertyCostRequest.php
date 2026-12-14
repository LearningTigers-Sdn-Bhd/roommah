<?php

declare(strict_types=1);

namespace App\Http\Requests\Owners;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

final class StopPropertyCostRequest extends FormRequest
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
        return ['month' => ['required', 'string', 'date_format:Y-m', 'regex:/\A20[0-9]{2}-/']];
    }

    public function month(): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m', (string) $this->validated('month'));
    }
}
