<?php

declare(strict_types=1);

namespace App\Http\Requests\Channels;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The adapter settings typed on the Connect form. Channex decides which params exist, so only the shape is checked
 * here; the mapper keeps the params the adapter lists.
 */
final class StoreChannelConnectionRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'input' => ['required', 'array', 'max:30'],
            'input.*' => ['nullable', 'scalar', 'max:255'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function settings(): array
    {
        /** @var array<string, mixed> $input */
        $input = $this->validated('input');

        return $input;
    }
}
