<?php

declare(strict_types=1);

namespace App\Services\AiAssistant;

use App\Ai\AssistantContext;
use App\Data\AiAssistant\ChatThreadData;
use App\Data\AiAssistant\ChatTurnData;
use App\Enums\AiAssistant\AiPlace;
use App\Models\AiAssistant\AiThread;
use App\Models\AiAssistant\AiTurn;
use App\Models\Property\Property;
use Illuminate\Database\Eloquent\Builder;

final class ChatThreads
{
    public function __construct(private readonly AssistantAccess $access) {}

    public function owned(AssistantContext $context, string $owner, ?string $id): ?AiThread
    {
        abort_if($this->access->check($context) === null, 404);
        if ($id === null) {
            return null;
        }

        return AiThread::query()->where('property_id', $context->propertyId)->where('owner_hash', $owner)
            ->where('place', self::place($context))->where('reservation_unit_id', $context->stayId)->findOrFail($id);
    }

    public static function place(AssistantContext $context): AiPlace
    {
        return $context->stayId === null ? AiPlace::Lobby : AiPlace::Stay;
    }

    /** @return Builder<AiTurn> */
    public function turns(AiThread $thread): Builder
    {
        return AiTurn::query()->where('property_id', $thread->property_id)->where('ai_thread_id', $thread->id);
    }

    /** @return array{thread: ?ChatThreadData, turns: list<ChatTurnData>} */
    public function show(?AiThread $thread): array
    {
        $turns = [];
        if ($thread !== null) {
            foreach ($this->turns($thread)->latest('id')->limit(50)->get()->reverse() as $turn) {
                $turns[] = ChatTurnData::forTurn($turn);
            }
        }

        return ['thread' => $thread === null ? null : ChatThreadData::forThread($thread), 'turns' => $turns];
    }

    /** @return list<ChatThreadData> */
    public function inbox(Property $property): array
    {
        $threads = [];
        foreach (AiThread::query()->where('property_id', $property->id)->whereNotNull('escalated_at')
            ->whereNull('resolved_at')->latest('escalated_at')->orderBy('id')->limit(100)->get() as $thread) {
            $threads[] = ChatThreadData::forThread($thread);
        }

        return $threads;
    }

    public function escalated(Property $property, string $id): AiThread
    {
        return AiThread::query()->where('property_id', $property->id)->whereNotNull('escalated_at')->findOrFail($id);
    }
}
