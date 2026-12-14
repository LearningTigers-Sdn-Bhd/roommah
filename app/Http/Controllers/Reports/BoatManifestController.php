<?php

declare(strict_types=1);

namespace App\Http\Controllers\Reports;

use App\Enums\Staff\PermissionEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\Transportation\BoatBoardRequest;
use App\Models\Property\Property;
use App\Services\BusinessDates\PropertyBusinessDate;
use App\Services\Reports\BoatBoard;
use App\Services\Reports\BoatManifest;
use Symfony\Component\HttpFoundation\Response;

final class BoatManifestController extends Controller
{
    public function __invoke(BoatBoardRequest $request, Property $property, BoatBoard $board, BoatManifest $manifest, PropertyBusinessDate $businessDate): Response
    {
        $date = $request->boardDate() ?? $businessDate->date($property)->toDateString();
        $direction = $request->direction();
        $canViewGuests = $request->user()?->can(PermissionEnum::GuestsView->value) ?? false;
        $groups = $board->forDate($property, $date, $direction, $canViewGuests, manifest: true, rowKeys: $request->rowKeys())['groups'];

        $response = $manifest->response($property, $date, $direction, $request->manifestFormat(), $groups);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}
