<?php

declare(strict_types=1);

namespace App\Http\Controllers\EInvoice;

use App\Actions\EInvoice\SubmitFolioEInvoice;
use App\Http\Controllers\Controller;
use App\Models\Folio\Folio;
use App\Models\Property\Property;
use App\Models\User;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class EInvoiceFolioController extends Controller
{
    public function store(Request $request, Property $property, Folio $folio, SubmitFolioEInvoice $submit): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $record = $submit($actor, $property, $folio);
        Toast::success(__('E-invoice sent to LHDN. Its status is :status.', ['status' => $record->status->value]));

        return to_route('finance.e-invoices.show', [$property, $record->id]);
    }
}
