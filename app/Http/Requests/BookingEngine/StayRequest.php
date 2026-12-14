<?php

declare(strict_types=1);

namespace App\Http\Requests\BookingEngine;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The stay and party of one room. The server decides availability and price; these rules only keep the input well formed.
 */
class StayRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'arrival' => ['required', 'date_format:Y-m-d'],
            'departure' => ['required', 'date_format:Y-m-d', 'after:arrival'],
            'adults' => ['required', 'integer', 'min:1', 'max:50'],
            'child_ages' => ['sometimes', 'array', 'list', 'max:20'],
            'child_ages.*' => ['integer', 'min:0', 'max:17'],
            'nationality' => ['sometimes', 'nullable', 'string', 'size:2', 'alpha:ascii'],
        ];
    }

    public function arrival(): CarbonImmutable
    {
        return CarbonImmutable::parse((string) $this->validated('arrival'))->startOfDay();
    }

    public function departure(): CarbonImmutable
    {
        return CarbonImmutable::parse((string) $this->validated('departure'))->startOfDay();
    }

    /**
     * @return list<int>
     */
    public function childAges(): array
    {
        return array_values(array_map(intval(...), (array) $this->validated('child_ages', [])));
    }

    public function nationality(): ?string
    {
        $value = $this->validated('nationality');

        return is_string($value) && $value !== '' ? mb_strtoupper($value) : null;
    }
}
