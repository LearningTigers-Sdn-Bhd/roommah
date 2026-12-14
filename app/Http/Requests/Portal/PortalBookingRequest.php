<?php

declare(strict_types=1);

namespace App\Http\Requests\Portal;

use App\Support\Input;
use Closure;
use Illuminate\Contracts\Validation\Validator;

/**
 * A portal booking: the quoted lines, the total the page showed and one guest per room or bed.
 */
final class PortalBookingRequest extends PortalQuoteRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'external_reference' => Input::optionalText($this->input('external_reference')),
            'expected_total' => Input::text($this->input('expected_total')),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'external_reference' => ['nullable', 'string', 'max:100'],
            'expected_total' => ['required', 'string', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'lines.*.guests' => ['required', 'array', 'list', 'min:1', 'max:50'],
            'lines.*.guests.*.full_name' => ['required', 'string', 'max:150'],
            'lines.*.guests.*.phone' => ['nullable', 'string', 'max:20'],
            'lines.*.guests.*.email' => ['nullable', 'string', 'email', 'max:255'],
        ];
    }

    /**
     * @return list<Closure(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                foreach ((array) $this->input('lines') as $index => $line) {
                    if (count($line['guests']) !== (int) ($line['beds'] ?? 1)) {
                        $validator->errors()->add("lines.{$index}.guests", __('Enter one guest for each room or bed.'));
                    }
                }
            },
        ];
    }

    /**
     * Guest rows in unit order: lines in turn, one per room or bed.
     *
     * @return list<array<string, mixed>>
     */
    public function guests(): array
    {
        return array_values(array_merge(...array_map(
            static fn (array $line): array => $line['guests'],
            array_values($this->validated('lines')),
        )));
    }
}
