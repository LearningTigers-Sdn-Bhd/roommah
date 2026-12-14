<?php

declare(strict_types=1);

namespace App\Http\Controllers\Reservations;

use App\Actions\Folio\FolioStatusResult;
use App\Actions\Folio\ReopenFolio;
use App\Actions\Folio\VoidFolio;
use App\Actions\Reservations\CloseFolio;
use App\Enums\Folio\FolioStatus;
use App\Http\Controllers\Controller;
use App\Models\Folio\Folio;
use App\Models\Payments\Payment;
use App\Models\Property\Property;
use App\Models\Reservations\Reservation;
use App\Models\User;
use App\Services\Payments\PaymentReceiptBuilder;
use App\Services\Reservations\FolioInvoiceBuilder;
use App\Support\SafePdfFactory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Handles folio close, reopen, void, invoice PDF, and payment receipt PDF endpoints.
 */
final class ReservationFolioLifecycleController extends Controller
{
    public function close(
        Request $request,
        Property $property,
        Reservation $reservation,
        Folio $folio,
        CloseFolio $closeFolio,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $result = $closeFolio($user, $property, $reservation, $folio);

        if ($result->isRefused()) {
            return back()->withErrors(['folio' => $this->refusalMessage($result)]);
        }

        return back()->with('status', __('Folio closed with invoice :number.', ['number' => (string) $result->invoiceNumber]));
    }

    public function reopen(
        Request $request,
        Property $property,
        Reservation $reservation,
        Folio $folio,
        ReopenFolio $reopenFolio,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $result = $reopenFolio($user, $folio);

        if ($result->isRefused()) {
            return back()->withErrors(['folio' => $this->refusalMessage($result)]);
        }

        return back()->with('status', __('Folio reopened.'));
    }

    public function void(
        Request $request,
        Property $property,
        Reservation $reservation,
        Folio $folio,
        VoidFolio $voidFolio,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $result = $voidFolio($user, $folio);

        if ($result->isRefused()) {
            return back()->withErrors(['folio' => $this->refusalMessage($result)]);
        }

        return back()->with('status', __('Folio voided.'));
    }

    public function invoice(
        Property $property,
        Reservation $reservation,
        Folio $folio,
        FolioInvoiceBuilder $invoiceBuilder,
        SafePdfFactory $pdfFactory,
    ): Response {
        abort_if($folio->status !== FolioStatus::Closed || ! filled($folio->invoice_number), 404);

        $data = $invoiceBuilder->build($property, $reservation, $folio);
        $filename = 'invoice-'.preg_replace('/[^A-Za-z0-9\-_]/', '-', (string) $folio->invoice_number).'.pdf';

        return $pdfFactory->fromView('pdf.folio-invoice', $data)->stream($filename);
    }

    public function receipt(
        Property $property,
        Reservation $reservation,
        Folio $folio,
        Payment $payment,
        PaymentReceiptBuilder $receiptBuilder,
        SafePdfFactory $pdfFactory,
    ): Response {
        abort_if($payment->refund_of_id !== null || $payment->receipt_number === null, 404);

        $data = $receiptBuilder->build($property, $payment);
        $filename = 'receipt-'.preg_replace('/[^A-Za-z0-9\-_]/', '-', (string) $payment->receipt_number).'.pdf';

        return $pdfFactory->fromView('pdf.payment-receipt', $data)->stream($filename);
    }

    private function refusalMessage(FolioStatusResult $result): string
    {
        return match ($result->refusal) {
            FolioStatusResult::REFUSAL_NOT_OPEN => __('This folio is not open. Reload the page to see its current status.'),
            FolioStatusResult::REFUSAL_NOT_CLOSED => __('Only a closed folio can be reopened.'),
            FolioStatusResult::REFUSAL_BALANCE_NOT_ZERO => __('Settle the folio to a zero balance before closing it.'),
            FolioStatusResult::REFUSAL_UNITS_IN_HOUSE => __('Check out all in-house rooms linked to this folio before closing it.'),
            FolioStatusResult::REFUSAL_RECEIVES_SCHEDULED => __('Resolve incomplete projections or incoming charges before closing this folio.'),
            FolioStatusResult::REFUSAL_FOLIO_LOCKED => $result->reason ?? __('This folio is locked by a fiscal document and cannot be reopened.'),
            FolioStatusResult::REFUSAL_FOLIO_HAS_LINES => __('Only an empty folio with no posted lines can be voided.'),
            FolioStatusResult::REFUSAL_ONLINE_REFUND_PENDING => __('An online refund is waiting on Curlec. Wait for it to finish before closing this folio.'),
            default => __('This folio action cannot be completed in its current state.'),
        };
    }
}
