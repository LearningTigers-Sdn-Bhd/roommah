<?php

declare(strict_types=1);

namespace App\Http\Controllers\Reservations;

use App\Actions\Reservations\ImportArrivals;
use App\Enums\Staff\PermissionEnum;
use App\Exceptions\ActionRefused;
use App\Http\Controllers\Controller;
use App\Http\Requests\Reservations\ArrivalImportRequest;
use App\Models\Property\Property;
use App\Services\Reservations\ArrivalImportPlanner;
use App\Services\Reservations\ArrivalImportReader;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

final class ArrivalImportController extends Controller
{
    public function __construct(
        private ArrivalImportReader $reader,
        private ArrivalImportPlanner $planner,
        private ImportArrivals $importArrivals,
    ) {}

    public function create(Request $request, Property $property): InertiaResponse|JsonResponse
    {
        $payload = [
            'supported_formats' => ArrivalImportReader::SUPPORTED_FORMATS,
            'max_rows' => ArrivalImportReader::MAX_ROWS,
            'template_url' => route('reservations.import.template', ['property' => $property]),
            'can_change_price' => (bool) $request->user()?->can(PermissionEnum::ReservationsChangePrice->value),
        ];

        if ($request->expectsJson()) {
            return response()->json($payload);
        }

        return Inertia::render('Reservations/Import', $payload);
    }

    public function preview(ArrivalImportRequest $request, Property $property): JsonResponse
    {
        /** @var UploadedFile $file */
        $file = $request->file('file');

        try {
            $read = $this->reader->read($file);
            $preview = $this->planner->plan($property, $read['rows'], $read['format']);

            return response()->json(['preview' => $preview->toArray()]);
        } catch (ActionRefused $refused) {
            return response()->json([
                'message' => $refused->getMessage(),
                'error_code' => $refused->errorCode,
            ], $refused->status);
        }
    }

    public function store(ArrivalImportRequest $request, Property $property): JsonResponse
    {
        /** @var UploadedFile $file */
        $file = $request->file('file');
        $validated = $request->validated();
        $reason = isset($validated['reason']) && is_string($validated['reason']) ? $validated['reason'] : null;

        try {
            $result = ($this->importArrivals)($request->user(), $property, $file, $reason);

            return response()->json(
                ['result' => $result->toArray()],
                $result->createdCount > 0 ? 201 : 200,
            );
        } catch (ActionRefused $refused) {
            return response()->json([
                'message' => $refused->getMessage(),
                'error_code' => $refused->errorCode,
            ], $refused->status);
        }
    }

    public function template(Property $property): Response
    {
        return response($this->reader->templateCsv(), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="arrival-import-template.csv"',
        ]);
    }
}
