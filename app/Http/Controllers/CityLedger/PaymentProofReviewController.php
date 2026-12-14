<?php

declare(strict_types=1);

namespace App\Http\Controllers\CityLedger;

use App\Actions\CityLedger\AcceptPaymentProof;
use App\Actions\CityLedger\RejectPaymentProof;
use App\Http\Controllers\Controller;
use App\Http\Requests\CityLedger\AcceptPaymentProofRequest;
use App\Http\Requests\CityLedger\RejectPaymentProofRequest;
use App\Models\CityLedger\PaymentProof;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\CityLedger\PaymentProofResult;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The private slip file and its two review outcomes. The file is served only through the property-scoped route.
 */
final class PaymentProofReviewController extends Controller
{
    public function file(Property $property, PaymentProof $proof, Request $request): Response
    {
        $media = $proof->getFirstMedia(PaymentProof::FILE);
        abort_if($media === null || ! file_exists($media->getPath()), 404);

        return response()->file($media->getPath(), [
            'Content-Type' => $media->mime_type,
            'Cache-Control' => 'private, no-cache, no-store, must-revalidate',
        ]);
    }

    public function accept(
        AcceptPaymentProofRequest $request,
        Property $property,
        PaymentProof $proof,
        AcceptPaymentProof $acceptPaymentProof,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        $methodId = (int) $request->validated('payment_method_id');
        $result = $acceptPaymentProof($actor, $proof, $methodId > 0 ? $methodId : null);

        if ($result->isRefused()) {
            Toast::error($this->message((string) $result->refusal));

            return back();
        }

        Toast::success(__('Payment recorded from the slip.'));

        return back();
    }

    public function reject(
        RejectPaymentProofRequest $request,
        Property $property,
        PaymentProof $proof,
        RejectPaymentProof $rejectPaymentProof,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        if (! $rejectPaymentProof($actor, $proof, (string) $request->validated('reason'))) {
            Toast::error(__('This slip was already reviewed.'));

            return back();
        }

        Toast::success(__('Slip rejected. The company sees your reason.'));

        return back();
    }

    private function message(string $code): string
    {
        return match ($code) {
            PaymentProofResult::REFUSAL_ALREADY_REVIEWED => __('This slip was already reviewed.'),
            PaymentProofResult::REFUSAL_NO_TARGET => __('This slip has no company or open booking to record against.'),
            PaymentProofResult::REFUSAL_NO_METHOD => __('No active bank transfer method is configured.'),
            default => __('The payment could not be recorded. Check the slip and try again.'),
        };
    }
}
