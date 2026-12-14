<?php

declare(strict_types=1);

namespace App\Http\Requests\CityLedger;

use App\Enums\CityLedger\ArInvoiceType;
use App\Enums\Staff\PermissionEnum;
use App\Models\CityLedger\ArInvoice;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Voiding a credit note needs the credit note permission; voiding an invoice needs the invoice permission.
 */
final class VoidArInvoiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        $invoice = $this->route('invoice');
        $permission = $invoice instanceof ArInvoice && $invoice->type === ArInvoiceType::CreditNote
            ? PermissionEnum::CityLedgerCreditNote
            : PermissionEnum::CityLedgerInvoice;

        return (bool) $this->user()?->can($permission->value);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}
