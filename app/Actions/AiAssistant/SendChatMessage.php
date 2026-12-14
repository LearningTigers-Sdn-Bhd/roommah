<?php

declare(strict_types=1);

namespace App\Actions\AiAssistant;

use App\Ai\Agents\PropertyAssistant;
use App\Ai\AssistantContext;
use App\Ai\Tools\CheckRoomsAndPrices;
use App\Data\AiAssistant\ChatThreadData;
use App\Data\AiAssistant\ChatTurnData;
use App\Events\AiAssistant\ChatEscalated;
use App\Exceptions\ActionRefused;
use App\Models\AiAssistant\AiThread;
use App\Models\AiAssistant\AiTurn;
use App\Services\AiAssistant\ChatText;
use App\Services\AiAssistant\ChatThreads;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Ai\Exceptions\AiException;
use Laravel\Ai\Messages\AssistantMessage;
use Laravel\Ai\Messages\UserMessage;
use Laravel\Ai\Responses\AgentResponse;

final class SendChatMessage
{
    public function __construct(private readonly ChatThreads $threads) {}

    /** @return array{thread: ChatThreadData, turn: ChatTurnData, offers: ?array<array-key, mixed>} */
    public function __invoke(AssistantContext $context, string $owner, ?string $threadId, string $message, bool $handover): array
    {
        $lock = Cache::lock('ai-chat:'.$context->propertyId.':'.$owner, 180);
        if (! $lock->get()) {
            throw ActionRefused::because(__('Wait for the current reply, then try again.'), 'ai_chat_busy', 409);
        }

        try {
            $thread = $this->threads->owned($context, $owner, $threadId);
            $message = ChatText::redact($message);
            $waiting = $thread?->escalated_at !== null && $thread->resolved_at === null;
            $response = $handover || $waiting ? null : $this->answer($context, $thread, $message);
            $reply = $handover || $waiting ? __('Your message is with the front desk. Contact them directly if you need urgent help.')
                : ($response !== null && filled($response->text) ? ChatText::redact($response->text) : __('Chat could not answer. Contact the front desk for help.'));

            return [...$this->record($context, $owner, $thread, $message, $reply, $handover), 'offers' => $this->offers($response)];
        } finally {
            $lock->release();
        }
    }

    private function answer(AssistantContext $context, ?AiThread $thread, string $message): ?AgentResponse
    {
        $history = [];
        if ($thread !== null) {
            $recent = $this->threads->turns($thread)->whereNotNull('guest_text')->whereNotNull('reply')->latest('id')->limit(4)->get();
            foreach ($recent->reverse() as $turn) {
                $history[] = new UserMessage((string) $turn->guest_text);
                $history[] = new AssistantMessage((string) $turn->reply);
            }
        }

        try {
            return PropertyAssistant::make(context: $context)->withMessages($history)->prompt($message);
        } catch (AiException) {
            return null;
        }
    }

    /** @return array<array-key, mixed>|null */
    private function offers(?AgentResponse $response): ?array
    {
        $result = $response?->toolResults->last(static fn ($result): bool => $result->name === class_basename(CheckRoomsAndPrices::class));
        $payload = $result?->successful() ? json_decode($result->text(), true) : null;

        return is_array($payload) ? $payload : null;
    }

    /** @return array{thread: ChatThreadData, turn: ChatTurnData} */
    private function record(AssistantContext $context, string $owner, ?AiThread $thread, string $message, string $reply, bool $handover): array
    {
        return DB::transaction(function () use ($context, $owner, $thread, $message, $reply, $handover): array {
            $thread = $thread === null ? AiThread::query()->create([
                'property_id' => $context->propertyId, 'reservation_unit_id' => $context->stayId,
                'place' => ChatThreads::place($context), 'owner_hash' => $owner,
            ]) : AiThread::query()->where('property_id', $context->propertyId)->lockForUpdate()->findOrFail($thread->id);

            if ($handover && ($thread->escalated_at === null || $thread->resolved_at !== null)) {
                $thread->update(['escalated_at' => now(), 'resolved_at' => null]);
                event(new ChatEscalated($thread->property_id, $thread->id));
            }

            $turn = AiTurn::query()->create([
                'property_id' => $context->propertyId, 'ai_thread_id' => $thread->id,
                'guest_text' => $message, 'reply' => $reply, 'created_at' => now(),
            ]);

            return ['thread' => ChatThreadData::forThread($thread), 'turn' => ChatTurnData::forTurn($turn)];
        });
    }
}
