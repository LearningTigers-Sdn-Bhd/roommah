<?php

declare(strict_types=1);

namespace App\Http\Controllers\Events;

use App\Actions\Events\CancelEvent;
use App\Actions\Events\ConfirmEvent;
use App\Models\Events\Event;
use App\Models\Property\Property;
use App\Models\User;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class EventStatusController
{
    public function confirm(Request $request, Property $property, Event $event, ConfirmEvent $confirm): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $confirm($actor, $event);
        Toast::success(__('Event :number confirmed.', ['number' => $event->number]));

        return back();
    }

    public function cancel(Request $request, Property $property, Event $event, CancelEvent $cancel): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $cancel($actor, $event);
        Toast::success(__('Event :number cancelled. Refund the deposit or post a fee, then close the folio.', ['number' => $event->number]));

        return back();
    }
}
