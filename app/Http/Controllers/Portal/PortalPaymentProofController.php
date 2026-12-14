<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Actions\Portal\UploadPaymentProof;
use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsurePortalAccess;
use App\Http\Requests\Portal\UploadPaymentProofRequest;
use App\Models\CityLedger\ArInvoice;
use App\Models\CityLedger\PaymentProof;
use App\Models\Companies\Company;
use App\Models\Companies\CompanyUser;
use App\Models\Property\Property;
use App\Models\Reservations\Reservation;
use App\Models\User;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A company uploads a payment slip and opens its own file. Another company's slip answers 404.
 */
final class PortalPaymentProofController extends Controller
{
    public function store(
        UploadPaymentProofRequest $request,
        Property $property,
        UploadPaymentProof $uploadPaymentProof,
    ): RedirectResponse {
        $company = $this->company($request);
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validated();

        $reservation = isset($validated['reservation_id'])
            ? Reservation::query()->where('property_id', $property->id)->where('company_id', $company->id)->findOrFail((int) $validated['reservation_id'])
            : null;
        $invoice = isset($validated['ar_invoice_id'])
            ? ArInvoice::query()->where('property_id', $property->id)->where('company_id', $company->id)->findOrFail((int) $validated['ar_invoice_id'])
            : null;

        try {
            $uploadPaymentProof(
                $actor,
                $property,
                $company,
                $reservation,
                $invoice,
                (string) $validated['amount'],
                isset($validated['reference']) ? (string) $validated['reference'] : null,
                isset($validated['bank_account_id']) ? (int) $validated['bank_account_id'] : null,
                $request->file('file'),
            );
        } catch (\InvalidArgumentException $exception) {
            return back()->withErrors(['file' => $exception->getMessage()]);
        }

        Toast::success(__('Slip sent. The property will check it.'));

        return back();
    }

    public function file(Request $request, Property $property, PaymentProof $proof): Response
    {
        $company = $this->company($request);
        abort_unless($proof->company_id === $company->id && $proof->property_id === $property->id, 404);

        $media = $proof->getFirstMedia(PaymentProof::FILE);
        abort_if($media === null || ! file_exists($media->getPath()), 404);

        return response()->file($media->getPath(), [
            'Content-Type' => $media->mime_type,
            'Cache-Control' => 'private, no-cache, no-store, must-revalidate',
        ]);
    }

    private function company(Request $request): Company
    {
        $link = EnsurePortalAccess::link($request);

        if (! $link instanceof CompanyUser) {
            abort(404);
        }

        return $link->company;
    }
}
