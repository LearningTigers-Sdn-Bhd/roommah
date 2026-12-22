<?php

declare(strict_types=1);

namespace App\Actions\AiAssistant;

use App\Ai\Agents\PropertyAssistant;
use App\Ai\AssistantContext;
use App\Ai\Tools\CheckRoomsAndPrices;
use App\Ai\Tools\PropertyFacts;
use App\Ai\Tools\ReadMyStay;
use App\Data\AiAssistant\ChatThreadData;
use App\Data\AiAssistant\ChatTurnData;
use App\Enums\AiAssistant\AiOutcome;
use App\Events\AiAssistant\ChatEscalated;
use App\Exceptions\ActionRefused;
use App\Models\AiAssistant\AiThread;
use App\Models\AiAssistant\AiTurn;
use App\Models\AiAssistant\PropertyAiCredential;
use App\Services\AiAssistant\AiUsage;
use App\Services\AiAssistant\AssistantAccess;
use App\Services\AiAssistant\ChatText;
use App\Services\AiAssistant\ChatThreads;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Ai\Exceptions\AiException;
use Laravel\Ai\Messages\AssistantMessage;
use Laravel\Ai\Messages\UserMessage;
use Laravel\Ai\Responses\AgentResponse;

final class SendChatMessage
{
    private const int LOCK_WAIT_SECONDS = 20;

    public function __construct(private readonly ChatThreads $threads, private readonly AssistantAccess $access, private readonly AiUsage $usage) {}

    /** @return array{thread: ChatThreadData, turn: ChatTurnData, offers: ?array<array-key, mixed>} */
    public function __invoke(AssistantContext $context, string $owner, ?string $threadId, string $message, bool $handover, ?string $idempotencyKey = null): array
    {
        // Keep the spend check, provider call and usage write serial within a property, without a database transaction around HTTP.
        // Wait briefly so guests chatting at the same time queue instead of being refused.
        $lock = Cache::lock('ai-chat-property:'.$context->propertyId, 420);
        try {
            $lock->block(self::LOCK_WAIT_SECONDS);
        } catch (LockTimeoutException) {
            throw ActionRefused::because(__('The assistant is busy. Wait a moment, then send your message again.'), 'ai_chat_busy', 409);
        }

        try {
            $thread = $this->threads->owned($context, $owner, $threadId);
            $key = $idempotencyKey === null ? null : hash('sha256', $owner.'|'.$idempotencyKey);
            $fingerprint = $key === null ? null : hash_hmac('sha256', json_encode([$threadId, $message, $handover], JSON_THROW_ON_ERROR), (string) config('app.key'));
            if ($key !== null && ($replay = $this->replay($context, $key, $fingerprint)) !== null) {
                return $replay;
            }

            // A chat staff closed is over: this message starts a new one without its history.
            if ($thread?->closed_at !== null) {
                $thread = null;
            }

            return $this->send($context, $owner, $thread, ChatText::redact($message), $handover, $key, $fingerprint);
        } finally {
            $lock->release();
        }
    }

    /** @return array{thread: ChatThreadData, turn: ChatTurnData, offers: ?array<array-key, mixed>} */
    private function send(AssistantContext $context, string $owner, ?AiThread $thread, string $message, bool $handover, ?string $key, ?string $fingerprint): array
    {
        $started = now();
        $waiting = $thread?->escalated_at !== null && $thread->resolved_at === null;
        $response = null;
        if ($handover || $waiting) {
            $outcome = AiOutcome::Escalated;
            $reply = __('Your message is with the front desk. Contact them directly if you need urgent help.');
        } elseif ($this->capReached($context)) {
            $outcome = AiOutcome::CapReached;
            $reply = __('The assistant is unavailable for now. Please contact the front desk for help.');
        } else {
            $response = $this->answer($context, $thread, $message);
            $outcome = $response !== null && filled($response->text) ? AiOutcome::Answered : AiOutcome::Failed;
            $reply = $outcome === AiOutcome::Answered ? ChatText::redact($response->text)
                : __('Chat could not answer. Contact the front desk for help.');
        }

        $turn = ['guest_text' => $message, 'reply' => $reply, 'outcome' => $outcome, 'created_at' => $started,
            'request_key' => $key, 'request_fingerprint' => $fingerprint, ...($response === null ? [] : $this->usage->measure($response->usage))];

        return [...$this->record($context, $owner, $thread, $turn, $handover, $response), 'offers' => $this->offers($response)];
    }

    private function capReached(AssistantContext $context): bool
    {
        $property = $this->access->check($context)['property'] ?? null;
        abort_if($property === null, 404);
        $cap = PropertyAiCredential::query()->where('property_id', $property->id)->value('monthly_cap_micros');

        return $cap === null || $this->usage->spent($property) >= (int) $cap;
    }

    private function answer(AssistantContext $context, ?AiThread $thread, string $message): ?AgentResponse
    {
        $history = [];
        if ($thread !== null) {
            $recent = $this->threads->turns($thread)->where('created_at', '>', AiUsage::retentionCutoff())
                ->whereNotNull('guest_text')->whereNotNull('reply')->latest('id')->limit(4)->get();
            foreach ($recent->reverse() as $turn) {
                $history[] = new UserMessage((string) $turn->guest_text);
                $history[] = new AssistantMessage((string) $turn->reply);
            }
        }

        try {
            return PropertyAssistant::make(context: $context)->withMessages($history)->prompt($message);
        } catch (AiException|RequestException) {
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

    /** @return array{thread: ChatThreadData, turn: ChatTurnData, offers: null}|null */
    private function replay(AssistantContext $context, string $key, ?string $fingerprint): ?array
    {
        $turn = AiTurn::query()->where('property_id', $context->propertyId)->where('request_key', $key)->first();
        if ($turn === null) {
            return null;
        }
        if ($turn->request_fingerprint !== $fingerprint || $turn->created_at <= AiUsage::retentionCutoff()) {
            throw ActionRefused::because(__('This request key was already used. Use a new key for a new message.'), 'idempotency_conflict', 409);
        }
        $thread = AiThread::query()->where('property_id', $context->propertyId)->findOrFail($turn->ai_thread_id);

        return ['thread' => ChatThreadData::forThread($thread), 'turn' => ChatTurnData::forTurn($turn), 'offers' => null];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{thread: ChatThreadData, turn: ChatTurnData}
     */
    private function record(AssistantContext $context, string $owner, ?AiThread $thread, array $data, bool $handover, ?AgentResponse $response): array
    {
        return DB::transaction(function () use ($context, $owner, $thread, $data, $handover, $response): array {
            $thread = $thread === null ? AiThread::query()->create([
                'property_id' => $context->propertyId, 'reservation_unit_id' => $context->stayId,
                'place' => $context->place, 'owner_hash' => $owner,
            ]) : AiThread::query()->where('property_id', $context->propertyId)->lockForUpdate()->findOrFail($thread->id);

            if ($handover && ($thread->escalated_at === null || $thread->resolved_at !== null)) {
                $thread->update(['escalated_at' => now(), 'resolved_at' => null]);
                event(new ChatEscalated($thread->property_id, $thread->id));
            }

            $turn = AiTurn::query()->create([...$data, 'property_id' => $context->propertyId, 'ai_thread_id' => $thread->id]);
            foreach ($response->toolResults ?? [] as $result) {
                if (in_array($result->name, [class_basename(PropertyFacts::class), class_basename(ReadMyStay::class), class_basename(CheckRoomsAndPrices::class)], true)) {
                    $turn->tools()->create(['tool' => $result->name, 'succeeded' => $result->successful()]);
                }
            }

            return ['thread' => ChatThreadData::forThread($thread), 'turn' => ChatTurnData::forTurn($turn)];
        });
    }
}
