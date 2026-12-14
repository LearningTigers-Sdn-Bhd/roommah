<?php

declare(strict_types=1);

namespace App\Http\Controllers\EInvoice;

use App\Actions\EInvoice\CancelEInvoice;
use App\Http\Controllers\Controller;
use App\Http\Requests\EInvoice\CancelEInvoiceRequest;
use App\Models\Property\Property;
use App\Models\User;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;

final class EInvoiceCancelController extends Controller
{
    public function cancel(CancelEInvoiceRequest $request, Property $property, string $submission, CancelEInvoice $cancel): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $record = $cancel($actor, $property, (int) $submission, (string) $request->validated('reason'));
        Toast::success(__('E-invoice cancelled with LHDN.'));

        return to_route('finance.e-invoices.show', [$property, $record->id]);
    }
}
