<?php

declare(strict_types=1);

namespace App\Http\Controllers\EInvoice;

use App\Actions\EInvoice\RefreshEInvoiceStatus;
use App\Http\Controllers\Controller;
use App\Models\EInvoice\EInvoiceSubmission;
use App\Models\EInvoice\PropertyEInvoiceSetting;
use App\Models\Property\Property;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

final class EInvoiceSubmissionController extends Controller
{
    public function index(Property $property): InertiaResponse
    {
        $submissions = EInvoiceSubmission::query()->where('property_id', $property->id)
            ->select(['id', 'scope', 'type', 'status', 'document_number', 'folio_id', 'lhdn_uuid', 'total_amount', 'tax_amount', 'failure_reason', 'sent_at', 'validated_at'])
            ->orderByDesc('id')->paginate(25);

        return Inertia::render('finance/e-invoices/index', ['submissions' => $submissions, 'property' => ['code' => $property->code]]);
    }

    public function show(Property $property, string $submission): InertiaResponse
    {
        $record = $this->find($property, $submission);

        // The document itself stays on the server. The page gets the summary and LHDN's reference.
        return Inertia::render('finance/e-invoices/show', ['submission' => $record->only([
            'id', 'scope', 'type', 'status', 'document_number', 'lhdn_uuid', 'total_amount', 'tax_amount', 'failure_reason',
            'sent_at', 'validated_at', 'cancelled_at', 'cancel_reason', 'last_checked_at',
        ])]);
    }

    public function refresh(Property $property, string $submission, RefreshEInvoiceStatus $refresh): RedirectResponse
    {
        $record = $this->find($property, $submission);
        $settings = PropertyEInvoiceSetting::query()->where('property_id', $property->id)->firstOrFail();
        $refresh($settings, $record);
        Toast::success(__('Status checked with LHDN.'));

        return to_route('finance.e-invoices.show', [$property, $record->id]);
    }

    private function find(Property $property, string $submission): EInvoiceSubmission
    {
        return EInvoiceSubmission::query()->where('property_id', $property->id)
            ->whereKey(filter_var($submission, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0)->firstOrFail();
    }
}
