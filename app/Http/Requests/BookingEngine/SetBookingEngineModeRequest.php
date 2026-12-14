<?php

declare(strict_types=1);

namespace App\Http\Requests\BookingEngine;

use App\Enums\BookingEngine\BookingEngineMode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class SetBookingEngineModeRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'mode' => ['required_without:enabled', Rule::enum(BookingEngineMode::class)],
            'enabled' => ['required_without:mode', 'boolean'],
        ];
    }
}
