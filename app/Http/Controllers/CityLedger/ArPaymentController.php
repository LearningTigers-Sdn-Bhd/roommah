<?php

declare(strict_types=1);

namespace App\Http\Controllers\CityLedger;

use App\Actions\CityLedger\RecordArPayment;
use App\Actions\CityLedger\VoidArPayment;
use App\Http\Controllers\Controller;
use App\Http\Requests\CityLedger\RecordArPaymentRequest;
use App\Models\CityLedger\ArPayment;
use App\Models\Companies\Company;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\CityLedger\ArPaymentDirectory;
use App\Services\CityLedger\ArPaymentRefusals;
use App\Services\CityLedger\FolioPaymentReferences;
use App\Support\Toast;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The company payments tab and the payment actions: record, allocate, reverse, void.
 */
final class ArPaymentController extends Controller
{
    public function index(Property $property, Company $company, ArPaymentDirectory $directory): Response
    {
        return Inertia::render('city-ledger/companies/payments', [
            'company' => ['id' => $company->id, 'name' => $company->name],
            'payments' => $directory->payments($company),
            'openInvoices' => $directory->openInvoices($company),
            'methods' => $directory->methods($company)->map(static fn ($method): array => [
                'id' => $method->id,
                'name' => $method->name,
                'requires_reference' => $method->requires_reference,
            ])->all(),
            'slips' => $company->paymentProofs()
                ->with(['uploader:id,name', 'bankAccount:id,bank_name', 'invoice:id,number'])
                ->latest('id')
                ->get()
                ->map(static fn ($proof): array => [
                    'id' => $proof->id,
                    'amount' => (string) $proof->amount,
                    'reference' => $proof->reference,
                    'status' => $proof->status->value,
                    'status_label' => $proof->status->label(),
                    'sent_on' => $proof->created_at?->toDateString(),
                    'sent_by' => $proof->uploader?->name,
                    'invoice_number' => $proof->invoice?->number,
                    'bank' => $proof->bankAccount?->bank_name,
                    'reject_reason' => $proof->reject_reason,
                ])->all(),
            'currency' => (string) ($property->settings()->value('currency') ?? 'MYR'),
        ]);
    }

    public function store(
        RecordArPaymentRequest $request,
        Property $property,
        Company $company,
        RecordArPayment $recordArPayment,
        ArPaymentRefusals $refusals,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        $result = $recordArPayment($actor, $company, $request->paymentData(), $request->allocate());

        if ($result->isRefused()) {
            return back()->withErrors(['payment' => $refusals->message((string) $result->refusal)]);
        }

        Toast::success($result->replayed
            ? __('This payment was already recorded as :receipt.', ['receipt' => (string) $result->payment?->receipt_number])
            : __('Payment :receipt recorded.', ['receipt' => (string) $result->payment?->receipt_number]));

        return back();
    }

    public function referenceCheck(
        RecordArPaymentRequest $request,
        Property $property,
        Company $company,
        FolioPaymentReferences $references,
    ): JsonResponse {
        return response()->json([
            'warnings' => $references->warnings($company, (string) ($request->validated('reference') ?? '')),
        ]);
    }

    public function void(
        Property $property,
        Company $company,
        ArPayment $payment,
        VoidArPayment $voidArPayment,
        ArPaymentRefusals $refusals,
    ): RedirectResponse {
        $result = $voidArPayment(request()->user(), $payment);

        if ($result->isRefused()) {
            return back()->withErrors(['payment' => $refusals->message((string) $result->refusal)]);
        }

        Toast::success(__('Payment voided.'));

        return back();
    }
}
