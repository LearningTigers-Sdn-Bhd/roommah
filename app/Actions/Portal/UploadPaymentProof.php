<?php

declare(strict_types=1);

namespace App\Actions\Portal;

use App\Enums\CityLedger\ArInvoiceStatus;
use App\Enums\CityLedger\ArInvoiceType;
use App\Enums\CityLedger\PaymentProofStatus;
use App\Enums\Companies\CompanyStatus;
use App\Enums\Folio\FolioStatus;
use App\Models\Catalogues\PropertyBankAccount;
use App\Models\CityLedger\ArInvoice;
use App\Models\CityLedger\PaymentProof;
use App\Models\Companies\Company;
use App\Models\Folio\Folio;
use App\Models\Property\Property;
use App\Models\Reservations\Reservation;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Saves a company's bank-transfer slip on its booking or account. The file is checked by content, size limited,
 * stored on the private disk under a random name and bound to this property and company. It is not money.
 */
final class UploadPaymentProof
{
    public function __invoke(
        User $actor,
        Property $property,
        Company $company,
        ?Reservation $reservation,
        ?ArInvoice $invoice,
        string $amount,
        ?string $reference,
        ?int $bankAccountId,
        UploadedFile $file,
    ): PaymentProof {
        if ($company->status === CompanyStatus::Suspended) {
            throw new InvalidArgumentException('A suspended company cannot send a payment slip.');
        }

        if ($invoice instanceof ArInvoice && $invoice->company_id !== $company->id) {
            throw new InvalidArgumentException('The invoice belongs to another company.');
        }

        if ($reservation instanceof Reservation && $reservation->company_id !== $company->id) {
            throw new InvalidArgumentException('The booking belongs to another company.');
        }

        if (! preg_match('/^\d+(\.\d{1,2})?$/', $amount) || ! BigDecimal::of($amount)->isPositive()) {
            throw new InvalidArgumentException('Enter a positive amount.');
        }

        if ($invoice instanceof ArInvoice && ($invoice->status !== ArInvoiceStatus::Open || $invoice->type !== ArInvoiceType::Invoice)) {
            throw new InvalidArgumentException('This invoice is closed. Send the slip to your account instead.');
        }

        // A booking the company no longer owes on directly takes its slip against the invoice.
        if ($reservation instanceof Reservation && ! Folio::query()
            ->where('property_id', $property->id)
            ->where('reservation_id', $reservation->id)
            ->where('payer_company_id', $company->id)
            ->where('status', FolioStatus::Open->value)
            ->exists()) {
            throw new InvalidArgumentException('This booking is closed. Send the slip against its invoice or your account.');
        }

        if ($bankAccountId !== null && ! PropertyBankAccount::query()
            ->where('property_id', $property->id)
            ->whereKey($bankAccountId)
            ->exists()) {
            throw new InvalidArgumentException('The bank account is not available.');
        }

        return DB::transaction(function () use ($actor, $property, $company, $reservation, $invoice, $amount, $reference, $bankAccountId, $file): PaymentProof {
            $proof = new PaymentProof([
                'reservation_id' => $reservation?->id,
                'company_id' => $company->id,
                'ar_invoice_id' => $invoice?->id,
                'uploaded_by' => $actor->id,
                'amount' => $amount,
                'reference' => filled($reference) ? trim($reference) : null,
                'bank_account_id' => $bankAccountId,
                'status' => PaymentProofStatus::Submitted,
            ]);
            $proof->property_id = $property->id;
            $proof->save();

            $extension = strtolower($file->guessExtension() ?: 'bin');
            $name = (string) Str::uuid();

            $proof->addMedia($file)
                ->usingName($name)
                ->usingFileName($name.'.'.preg_replace('/[^a-z0-9]/i', '', $extension))
                ->toMediaCollection(PaymentProof::FILE);

            return $proof->refresh();
        });
    }
}
