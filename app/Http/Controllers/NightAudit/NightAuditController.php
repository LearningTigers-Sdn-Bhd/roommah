<?php

declare(strict_types=1);

namespace App\Http\Controllers\NightAudit;

use App\Actions\NightAudit\RunAuditFix;
use App\Actions\NightAudit\StartManualAudit;
use App\Enums\NightAudit\AuditFix;
use App\Http\Controllers\Controller;
use App\Http\Requests\NightAudit\RunAuditFixRequest;
use App\Http\Requests\NightAudit\RunNightAuditRequest;
use App\Http\Responses\ApiError;
use App\Models\Property\Property;
use App\Models\Reservations\Reservation;
use App\Models\User;
use App\Services\FrontDesk\FrontDeskRefusals;
use App\Services\NightAudit\AuditPanel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class NightAuditController extends Controller
{
    public function panel(Request $request, Property $property, AuditPanel $panel): Response
    {
        /** @var User $actor */
        $actor = $request->user();

        return Inertia::render('night-audit/panel', ['panel' => $panel->forProperty($property, $actor)]);
    }

    public function show(Request $request, Property $property, AuditPanel $panel): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        return response()->json($panel->forProperty($property, $actor));
    }

    public function result(Property $property, string $audit, AuditPanel $panel): JsonResponse
    {
        return response()->json($panel->result($property, (int) $audit));
    }

    public function run(RunNightAuditRequest $request, Property $property, StartManualAudit $start): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $data = $request->validated();
        $start($property, $actor, (int) $data['business_date_id'], (bool) ($data['force'] ?? false),
            $data['reason'] ?? null, isset($data['resume_attempt']) ? (int) $data['resume_attempt'] : null);

        return response()->json(['accepted' => true, 'business_date_id' => (int) $data['business_date_id']], 202);
    }

    public function fix(RunAuditFixRequest $request, Property $property, Reservation $reservation, RunAuditFix $fix, FrontDeskRefusals $refusals): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $data = $request->validated();
        $result = $fix($property, $actor, $reservation->id, AuditFix::from((string) $data['fix']), isset($data['unit_id']) ? (int) $data['unit_id'] : null);

        if ($result['processed'] === 0 && $result['refusals'] === []) {
            return ApiError::response('stale_audit_item', __('The audit item has changed. Refresh the panel.'), 422);
        }

        $details = array_map(static fn (string $code): array => [
            'code' => $code,
            'message' => $code === 'stale_audit_item' ? __('The audit item has changed. Refresh the panel.') : $refusals->message($code),
        ], $result['refusals']);

        return response()->json(['processed' => $result['processed'], 'refusals' => (object) $details], $result['processed'] > 0 ? 200 : 422);
    }
}
