<?php

declare(strict_types=1);

namespace App\Http\Controllers\EInvoice;

use App\Actions\EInvoice\IssueEInvoiceCreditNote;
use App\Http\Controllers\Controller;
use App\Http\Requests\EInvoice\IssueCreditNoteRequest;
use App\Models\Property\Property;
use App\Models\User;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;

final class EInvoiceCreditNoteController extends Controller
{
    public function store(IssueCreditNoteRequest $request, Property $property, string $submission, IssueEInvoiceCreditNote $issue): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $record = $issue($actor, $property, (int) $submission, $request->amount(), $request->boolean('refund'));
        Toast::success(__('Credit note sent to LHDN. Its status is :status.', ['status' => $record->status->value]));

        return to_route('finance.e-invoices.show', [$property, $record->id]);
    }
}
