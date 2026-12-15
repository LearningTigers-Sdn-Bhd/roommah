<?php

declare(strict_types=1);

namespace App\Http\Controllers\Events;

use App\Actions\Events\CloseEventFolio;
use App\Actions\Events\ReopenEventFolio;
use App\Actions\Events\SettleEventToCityLedger;
use App\Actions\Events\VoidEventInvoiceAndReopen;
use App\Actions\Folio\FolioStatusResult;
use App\Enums\Folio\FolioStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Events\EventFolioVoucherRequest;
use App\Models\Events\Event;
use App\Models\Folio\Folio;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\CityLedger\ArInvoiceRefusals;
use App\Services\Events\EventFolioVoucher;
use App\Services\Reservations\FolioInvoiceBuilder;
use App\Support\SafePdfFactory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Close, reopen, city ledger settlement, voucher and invoice of an event folio. Closing completes a Confirmed event;
 * reopening confirms a Completed event again.
 */
final class EventFolioLifecycleController extends Controller
{
    public function close(Request $request, Property $property, Event $event, Folio $folio, CloseEventFolio $closeEventFolio): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $result = $closeEventFolio($user, $property, $event, $folio);

        if ($result->isRefused()) {
            return back()->withErrors(['folio' => $this->refusalMessage($result)]);
        }

        return back()->with('status', __('Folio closed with invoice :number.', ['number' => (string) $result->invoiceNumber]));
    }

    public function reopen(Request $request, Property $property, Event $event, Folio $folio, ReopenEventFolio $reopenEventFolio): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $result = $reopenEventFolio($user, $event, $folio);

        if ($result->isRefused()) {
            return back()->withErrors(['folio' => $this->refusalMessage($result)]);
        }

        return back()->with('status', __('Folio reopened.'));
    }

    public function settleCityLedger(
        Request $request,
        Property $property,
        Event $event,
        Folio $folio,
        SettleEventToCityLedger $settle,
        ArInvoiceRefusals $refusals,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $result = $settle($user, $event, $folio);

        if ($result->isRefused()) {
            return back()->withErrors(['folio' => $refusals->message((string) $result->refusal, $result->details)]);
        }

        return back()->with('status', __('Settled to the city ledger as invoice :number.', ['number' => (string) $result->invoice?->number]));
    }

    public function voidInvoiceAndReopen(
        Request $request,
        Property $property,
        Event $event,
        Folio $folio,
        VoidEventInvoiceAndReopen $voidAndReopen,
        ArInvoiceRefusals $refusals,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $result = $voidAndReopen($user, $event, $folio);

        if ($result->isRefused()) {
            return back()->withErrors(['folio' => $refusals->message((string) $result->refusal, $result->details)]);
        }

        return back()->with('status', __('Invoice voided and folio reopened.'));
    }

    public function voucher(
        EventFolioVoucherRequest $request,
        Property $property,
        Event $event,
        Folio $folio,
        EventFolioVoucher $voucher,
        SafePdfFactory $pdf,
    ): Response {
        abort_if($folio->status === FolioStatus::Voided, 404);
        $ids = array_map(intval(...), $request->validated('lines'));

        return $pdf->fromView('pdf.folio-voucher', $voucher->build($property, $event, $folio, array_values($ids)))->stream('voucher.pdf');
    }

    public function invoice(Property $property, Event $event, Folio $folio, FolioInvoiceBuilder $invoiceBuilder, SafePdfFactory $pdf): Response
    {
        abort_if($folio->status !== FolioStatus::Closed || ! filled($folio->invoice_number), 404);

        $filename = 'invoice-'.preg_replace('/[^A-Za-z0-9\-_]/', '-', (string) $folio->invoice_number).'.pdf';

        return $pdf->fromView('pdf.folio-invoice', $invoiceBuilder->build($property, null, $folio))->stream($filename);
    }

    private function refusalMessage(FolioStatusResult $result): string
    {
        return match ($result->refusal) {
            FolioStatusResult::REFUSAL_NOT_OPEN => __('This folio is not open. Reload the page to see its current status.'),
            FolioStatusResult::REFUSAL_NOT_CLOSED => __('Only a closed folio can be reopened.'),
            FolioStatusResult::REFUSAL_BALANCE_NOT_ZERO => __('Settle the folio to a zero balance before closing it.'),
            FolioStatusResult::REFUSAL_FOLIO_LOCKED => $result->reason ?? __('This folio is locked by a fiscal document and cannot be reopened.'),
            FolioStatusResult::REFUSAL_ONLINE_REFUND_PENDING => __('An online refund is waiting on Curlec. Wait for it to finish before closing this folio.'),
            default => __('This folio action cannot be completed in its current state.'),
        };
    }
}
