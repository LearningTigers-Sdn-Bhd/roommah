<?php

declare(strict_types=1);

namespace App\Http\Requests\Portal;

use App\Models\CityLedger\PaymentProof;
use App\Support\Input;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A payment slip: an image or PDF up to 10 MB, the amount and the bank reference. The file is checked by
 * content in the Action as well.
 */
final class UploadPaymentProofRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'amount' => Input::text($this->input('amount')),
            'reference' => Input::optionalText($this->input('reference')),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'amount' => ['required', 'string', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'reference' => ['nullable', 'string', 'max:100'],
            'bank_account_id' => ['nullable', 'integer', 'min:1', 'max:9223372036854775807'],
            'ar_invoice_id' => ['nullable', 'integer', 'min:1', 'max:9223372036854775807'],
            'reservation_id' => ['nullable', 'integer', 'min:1', 'max:9223372036854775807'],
            'file' => [
                'required', 'file',
                'max:'.(PaymentProof::MAX_BYTES / 1024),
                'mimetypes:'.implode(',', PaymentProof::MIME_TYPES),
            ],
        ];
    }
}
