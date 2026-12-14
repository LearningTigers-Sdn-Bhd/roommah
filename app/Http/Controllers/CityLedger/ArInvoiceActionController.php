<?php

declare(strict_types=1);

namespace App\Http\Controllers\CityLedger;

use App\Actions\CityLedger\IssueCreditNote;
use App\Actions\CityLedger\VoidArInvoice;
use App\Actions\CityLedger\VoidInvoiceAndReopenFolio;
use App\Http\Controllers\Controller;
use App\Http\Requests\CityLedger\IssueCreditNoteRequest;
use App\Http\Requests\CityLedger\VoidArInvoiceRequest;
use App\Models\CityLedger\ArInvoice;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\CityLedger\ArInvoiceRefusals;
use App\Services\CityLedger\ArInvoiceResult;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Credit note, void, and void-and-reopen on a city ledger document.
 */
final class ArInvoiceActionController extends Controller
{
    public function creditNote(
        IssueCreditNoteRequest $request,
        Property $property,
        ArInvoice $invoice,
        IssueCreditNote $issueCreditNote,
        ArInvoiceRefusals $refusals,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        $result = $issueCreditNote($actor, $invoice, (string) $request->validated('amount'), (string) $request->validated('reason'));

        return $this->respond($result, $refusals, __('Credit note issued.'), $invoice);
    }

    public function void(
        VoidArInvoiceRequest $request,
        Property $property,
        ArInvoice $invoice,
        VoidArInvoice $voidArInvoice,
        ArInvoiceRefusals $refusals,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        $result = $voidArInvoice($actor, $invoice);

        return $this->respond($result, $refusals, __('Document voided.'), $invoice);
    }

    public function voidAndReopen(
        Request $request,
        Property $property,
        ArInvoice $invoice,
        VoidInvoiceAndReopenFolio $voidAndReopen,
        ArInvoiceRefusals $refusals,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        $result = $voidAndReopen($actor, $invoice);

        return $this->respond($result, $refusals, __('Invoice voided and folio reopened.'), $invoice);
    }

    private function respond(
        ArInvoiceResult $result,
        ArInvoiceRefusals $refusals,
        string $success,
        ArInvoice $invoice,
    ): RedirectResponse {
        if ($result->isRefused()) {
            return back()->withErrors(['invoice' => $refusals->message((string) $result->refusal, $result->details)]);
        }

        Toast::success($success);

        return back(fallback: route('finance.city-ledger.invoices.show', [
            'property' => $invoice->property->code,
            'invoice' => $invoice->id,
        ]));
    }
}
