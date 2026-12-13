<?php

declare(strict_types=1);

namespace App\Http\Requests\FrontDesk;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates payment IDs requested for a combined group check-out receipt PDF.
 */
final class CheckOutGroupReceiptsRequest extends FormRequest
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
        return [
            'payments' => ['required', 'array', 'min:1', 'max:200'],
            'payments.*' => ['required', 'integer', 'min:1'],
        ];
    }

    /**
     * @return list<int>
     */
    public function paymentIds(): array
    {
        /** @var list<int|string> $ids */
        $ids = $this->validated('payments', []);

        return array_values(array_unique(array_map(intval(...), $ids)));
    }
}
