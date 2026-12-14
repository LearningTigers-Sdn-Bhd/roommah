<?php

declare(strict_types=1);

namespace App\Http\Controllers\Reports;

use App\Enums\Staff\PermissionEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\Transportation\TransferBoardRequest;
use App\Models\Property\Property;
use App\Services\BusinessDates\PropertyBusinessDate;
use App\Services\Reports\TransferBoardRows;
use App\Services\Reports\TransferManifest;
use Symfony\Component\HttpFoundation\Response;

final class TransferManifestController extends Controller
{
    public function __invoke(TransferBoardRequest $request, Property $property, TransferBoardRows $transfers, TransferManifest $manifest, PropertyBusinessDate $businessDate): Response
    {
        $date = $request->boardDate() ?? $businessDate->date($property)->toDateString();
        $canViewGuests = $request->user()?->can(PermissionEnum::GuestsView->value) ?? false;
        $rows = $transfers->forDate($property, $date, $canViewGuests, manifest: true, rowKeys: $request->rowKeys());

        $response = $manifest->response($property, $date, $request->manifestFormat(), $rows);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}
