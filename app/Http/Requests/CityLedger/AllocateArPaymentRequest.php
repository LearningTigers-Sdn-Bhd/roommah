<?php

declare(strict_types=1);

namespace App\Http\Requests\CityLedger;

use App\Support\Input;
use Illuminate\Foundation\Http\FormRequest;

final class AllocateArPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $rows = $this->input('allocations');

        if (! is_array($rows)) {
            return;
        }

        $this->merge([
            'allocations' => array_map(static fn (mixed $row): mixed => is_array($row) ? [
                'invoice_id' => $row['invoice_id'] ?? null,
                'amount' => Input::text($row['amount'] ?? null),
            ] : $row, $rows),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'allocations' => ['required', 'array', 'min:1', 'max:100'],
            'allocations.*.invoice_id' => ['required', 'integer', 'distinct', 'min:1', 'max:9223372036854775807'],
            'allocations.*.amount' => ['required', 'string', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
        ];
    }

    /**
     * @return array<int, string>
     */
    public function amounts(): array
    {
        $amounts = [];

        foreach ($this->validated()['allocations'] as $row) {
            $amounts[(int) $row['invoice_id']] = (string) $row['amount'];
        }

        return $amounts;
    }
}
