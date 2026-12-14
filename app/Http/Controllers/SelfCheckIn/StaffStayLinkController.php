<?php

declare(strict_types=1);

namespace App\Http\Controllers\SelfCheckIn;

use App\Actions\SelfCheckIn\IssueStayLink;
use App\Actions\SelfCheckIn\RevokeStayAccess;
use App\Http\Controllers\Controller;
use App\Models\Property\Property;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class StaffStayLinkController extends Controller
{
    public function issue(Request $request, Property $property, int $reservation, int $unit, IssueStayLink $issue): Response|RedirectResponse
    {
        $issue($property, $reservation, $unit, sendEmail: true);

        return $this->status($request, $property, $reservation, __('Stay link sent.'));
    }

    public function revoke(Request $request, Property $property, int $reservation, int $unit, RevokeStayAccess $revoke): Response|RedirectResponse
    {
        $revoke($property, $reservation, $unit);

        return $this->status($request, $property, $reservation, __('Stay access revoked.'));
    }

    private function status(Request $request, Property $property, int $reservation, string $message): Response|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->noContent();
        }

        Toast::success($message);

        return to_route('reservations.show', ['property' => $property->code, 'reservation' => $reservation]);
    }
}
