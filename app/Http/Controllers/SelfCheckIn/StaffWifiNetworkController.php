<?php

declare(strict_types=1);

namespace App\Http\Controllers\SelfCheckIn;

use App\Actions\SelfCheckIn\SaveWifiNetwork;
use App\Http\Controllers\Controller;
use App\Http\Requests\SelfCheckIn\SaveWifiNetworkRequest;
use App\Models\Property\Property;
use Illuminate\Http\Response;

final class StaffWifiNetworkController extends Controller
{
    public function __invoke(SaveWifiNetworkRequest $request, Property $property, SaveWifiNetwork $save): Response
    {
        $save($property, $request->validated('ssid'), $request->validated('password'), (bool) $request->validated('active'));

        return response()->noContent();
    }
}
