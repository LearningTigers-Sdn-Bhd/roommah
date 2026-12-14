<?php

declare(strict_types=1);

namespace App\Http\Controllers\Channels;

use App\Http\Controllers\Controller;
use App\Models\Property\Property;
use App\Services\Channels\ChannelOwnerOverview;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Read-only Channels status and capability page for property owners and authorized staff.
 */
final class ChannelController extends Controller
{
    public function index(Property $property, ChannelOwnerOverview $overview): Response
    {
        return Inertia::render('property/channels/index', [
            'propertyCode' => $property->code,
            ...$overview->forProperty($property),
        ]);
    }
}
