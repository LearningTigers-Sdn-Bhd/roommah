<?php

declare(strict_types=1);

namespace App\Http\Controllers\AiAssistant;

use App\Actions\AiAssistant\CloseChat;
use App\Actions\AiAssistant\ResolveChat;
use App\Enums\AiAssistant\AiPlace;
use App\Http\Controllers\Controller;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\AiAssistant\ChatThreads;
use App\Services\AiAssistant\StaffChatInbox;
use App\Services\BusinessDates\PropertyToday;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

final class StaffChatController extends Controller
{
    public function index(Request $request, Property $property, StaffChatInbox $inbox, PropertyToday $today): Response
    {
        /** @var User $viewer */
        $viewer = $request->user();
        $view = $request->string('view')->toString() === 'all' ? 'all' : 'waiting';
        $place = AiPlace::tryFrom($request->string('place')->toString());
        $request->validate(['from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d']]);
        $from = $request->string('from')->toString() ?: null;
        $to = $request->string('to')->toString() ?: $from;
        // Days are the hotel's days; timestamps are stored in the app time zone.
        $start = static fn (string $date): CarbonImmutable => CarbonImmutable::parse($date, $today->timeZone($property))
            ->setTimezone((string) config('app.timezone'));

        return Inertia::render('ai-assistant/inbox', [
            'view' => $view,
            'place' => $place?->value,
            'range' => $from === null ? null : ['from' => $from, 'to' => $to],
            'threads' => fn (): array => $inbox->list($property, $viewer, $view === 'waiting', $place,
                $from === null ? null : $start($from), $to === null ? null : $start($to)->addDay()),
            'waitingCount' => fn (): int => $inbox->waitingCount($property),
        ]);
    }

    public function show(Request $request, Property $property, string $thread, StaffChatInbox $inbox, ChatThreads $threads): JsonResponse
    {
        /** @var User $viewer */
        $viewer = $request->user();
        $found = $inbox->find($property, $thread);

        return response()->json(['thread' => $inbox->row($found, $viewer), 'turns' => $threads->show($found)['turns']]);
    }

    public function resolve(Request $request, Property $property, string $thread, StaffChatInbox $inbox, ResolveChat $resolve): HttpResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $resolve($actor, $inbox->find($property, $thread));

        return response()->noContent();
    }

    public function close(Request $request, Property $property, string $thread, StaffChatInbox $inbox, CloseChat $close): HttpResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $close($actor, $inbox->find($property, $thread));

        return response()->noContent();
    }
}
