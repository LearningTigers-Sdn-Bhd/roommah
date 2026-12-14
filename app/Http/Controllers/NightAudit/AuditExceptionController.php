<?php

declare(strict_types=1);

namespace App\Http\Controllers\NightAudit;

use App\Actions\NightAudit\DismissAuditException;
use App\Actions\NightAudit\RetryRoomCharge;
use App\Http\Controllers\Controller;
use App\Http\Requests\NightAudit\DismissAuditExceptionRequest;
use App\Http\Responses\ApiError;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\Folio\FolioRefusals;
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

    public function dismiss(DismissAuditExceptionRequest $request, Property $property, string $exception, DismissAuditException $dismiss): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $dismiss($property, $actor, (int) $exception, (string) $request->validated('reason'));

        return response()->json(['resolved' => true]);
    }
}
