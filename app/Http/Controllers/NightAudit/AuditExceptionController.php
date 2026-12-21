<?php

declare(strict_types=1);

namespace App\Http\Controllers\NightAudit;

use App\Actions\NightAudit\DismissAuditException;
use App\Actions\NightAudit\FixPackageNightPrice;
use App\Actions\NightAudit\RetryRoomCharge;
use App\Enums\Staff\PermissionEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\NightAudit\DismissAuditExceptionRequest;
use App\Http\Responses\ApiError;
use App\Models\NightAudit\NightAuditException;
use App\Models\Property\Property;
use App\Models\Reservations\UnitNight;
use App\Models\User;
use App\Services\Folio\FolioRefusals;
use App\Services\NightAudit\PackageNightRespread;
use Brick\Money\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class AuditExceptionController extends Controller
{
    public function retry(Request $request, Property $property, string $exception, RetryRoomCharge $retry, FolioRefusals $refusals): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $result = $retry($property, $actor, (int) $exception);

        return $result->refusal === null
            ? response()->json(['resolved' => true, 'replayed' => $result->replayed, 'line_id' => $result->line()?->id])
            : ApiError::response($result->refusal, $result->message ?? ($refusals->message($result->refusal) ?: __('This exception could not be retried. Refresh the panel and check the stay and folio.')), 422);
    }

    public function previewPrice(Request $request, Property $property, string $exception, PackageNightRespread $respread): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $row = NightAuditException::query()->where('property_id', $property->id)->findOrFail((int) $exception);
        $spread = $respread->forException($row);

        if ($spread->refusal !== null) {
            return $this->refused($spread->refusal);
        }

        $night = static fn (UnitNight $night, ?Money $amount = null): array => [
            'date' => $night->date->toDateString(), 'old_amount' => $night->amount,
            'new_amount' => $amount === null ? null : (string) $amount->getAmount(), 'charged' => $spread->isCharged($night),
        ];

        return response()->json([
            'total' => (string) $spread->total?->getAmount(),
            'whole_stay' => $spread->wholeStay,
            'can_apply' => ! $spread->needsChangePrice() || $actor->can(PermissionEnum::ReservationsChangePrice->value),
            'nights' => array_map($night, $spread->nights, $spread->amounts),
            'kept' => array_map($night, $spread->chargedNights),
        ]);
    }

    public function fixPrice(Request $request, Property $property, string $exception, FixPackageNightPrice $fix): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $result = $fix($property, $actor, (int) $exception);

        return $result->refusal === null ? response()->json(['resolved' => true]) : $this->refused($result->refusal);
    }

    private function refused(string $code): JsonResponse
    {
        return ApiError::response($code, match ($code) {
            'package_below_inclusions' => __('The package price left cannot cover these nights\' inclusions. Change the price on the reservation.'),
            'change_price_required' => __('Changing charged or hand-set night prices needs the Change price permission.'),
            'not_package_night' => __('This is not a package night whose price needs fixing.'),
            default => __('The price could not be fixed. Refresh and check the stay and folio.'),
        }, 422);
    }

    public function dismiss(DismissAuditExceptionRequest $request, Property $property, string $exception, DismissAuditException $dismiss): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $dismiss($property, $actor, (int) $exception, (string) $request->validated('reason'));

        return response()->json(['resolved' => true]);
    }
}
