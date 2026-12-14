<?php

declare(strict_types=1);

namespace App\Http\Controllers\Channels;

use App\Features\ChannelManager;
use App\Http\Controllers\Controller;
use App\Models\Property\Property;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Laravel\Pennant\Feature;

/**
 * Turns the channel manager on or off for one property. Turning it on sends nothing to Channex by itself: the first
 * sync starts the conversation. Turning it off answers 404 to every channel route for that property.
 */
final class AdminChannelFeatureController extends Controller
{
    public function __invoke(Request $request, Property $property): RedirectResponse
    {
        $active = $request->boolean('active');

        $active
            ? Feature::for($property)->activate(ChannelManager::class)
            : Feature::for($property)->deactivate(ChannelManager::class);

        Toast::success($active
            ? __('Channels are on for :property.', ['property' => $property->name])
            : __('Channels are off for :property.', ['property' => $property->name]));

        return to_route('admin.properties.show', ['property' => $property->code]);
    }
}
