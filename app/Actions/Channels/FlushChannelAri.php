<?php

declare(strict_types=1);

namespace App\Actions\Channels;

use App\Enums\Channels\ChannelPropertyStatus;
use App\Integrations\Channex\ChannexRequestFailed;
use App\Integrations\Channex\ChannexRetryLater;
use App\Models\Channels\ChannelAriChange;
use App\Models\Channels\ChannelProperty;
use App\Services\Channels\ChannelAriPayloadBuilder;
use App\Services\Channels\ChannelAriWindow;
use App\Services\Channels\ChannelManagerDriver;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Flushes waiting ARI outbox lines for one property in bounded `/restrictions` and `/availability` calls. Claims a
 * batch token before HTTP delivery so concurrent writes or older workers can never be marked sent by another batch.
 */
final class FlushChannelAri
{
    public const int MAX_BACKOFF = 900;

    private const int CLAIM_TTL_MINUTES = 10;

    private const int MAX_PAYLOAD_BYTES = 8_000_000;

    public function __construct(
        private ChannelAriWindow $window,
        private ChannelAriPayloadBuilder $payloadBuilder,
        private ChannelManagerDriver $driver,
    ) {}

    public function __invoke(ChannelProperty $channelProperty, bool $full = false): ?int
    {
        if ($channelProperty->status !== ChannelPropertyStatus::Synced) {
            return null;
        }

        if ($channelProperty->paused_until?->isFuture()) {
            return (int) now()->diffInSeconds($channelProperty->paused_until, true) + 1;
        }

        $channelProperty->loadMissing('property.settings');
        $batchToken = (string) Str::uuid();
        $changes = $this->payloadBuilder->claimBatch($channelProperty, $full, $batchToken, self::CLAIM_TTL_MINUTES);

        if ($changes->isEmpty()) {
            return null;
        }

        try {
            [$first, $last] = $this->window->forProperty($channelProperty->property);
            [$stale, $active] = $changes->partition(
                static fn (ChannelAriChange $change): bool => $change->date_to->lt($first) || $change->date_from->gt($last),
            );
            $this->markSent($stale, $batchToken, null);

            $currency = (string) ($channelProperty->property->settings->currency ?? 'MYR');
            $retryAfter = null;

            foreach ([
                [
                    $active->filter(static fn (ChannelAriChange $change): bool => $change->kind->isRestrictionCall()),
                    fn (Collection $part): array => $this->payloadBuilder->restrictions($channelProperty, $part, $currency, $first, $last),
                    $this->driver->pushRestrictions(...),
                ],
                [
                    $active->filter(static fn (ChannelAriChange $change): bool => ! $change->kind->isRestrictionCall()),
                    fn (Collection $part): array => $this->payloadBuilder->availability($channelProperty, $part, $first, $last),
                    $this->driver->pushAvailability(...),
                ],
            ] as [$part, $build, $push]) {
                if ($part->isNotEmpty()) {
                    $wait = $this->send($channelProperty, $part, $batchToken, $build, $push);
                    $retryAfter = max($retryAfter ?? 0, $wait ?? 0) ?: null;
                }
            }

            if ($retryAfter === null && $full) {
                $channelProperty->update(['full_synced_at' => now()]);
            }

            return $retryAfter;
        } catch (Throwable $exception) {
            $this->releaseClaim($channelProperty->id, $batchToken);

            throw $exception;
        }
    }

    /**
     * @param  Collection<int, ChannelAriChange>  $changes
     * @param  Closure(Collection<int, ChannelAriChange>): list<array<string, mixed>>  $build
     * @param  Closure(list<array<string, mixed>>): ?string  $push
     */
    private function send(
        ChannelProperty $channelProperty,
        Collection $changes,
        string $batchToken,
        Closure $build,
        Closure $push,
    ): ?int {
        try {
            $values = $build($changes);
            $taskId = null;

            foreach ($this->boundedChunks($values) as $chunk) {
                $taskId = $push($chunk) ?? $taskId;
            }
        } catch (ChannexRetryLater $exception) {
            return $this->defer($channelProperty, $changes, $batchToken, $exception);
        } catch (ChannexRequestFailed $exception) {
            $this->refuse($channelProperty, $changes, $batchToken, $exception);

            return null;
        }

        $this->markSent($changes, $batchToken, $taskId);
        $channelProperty->update(['changes_sent_at' => now(), 'paused_until' => null, 'last_error' => null]);

        return null;
    }

    /**
     * @param  list<array<string, mixed>>  $values
     * @return list<list<array<string, mixed>>>
     */
    private function boundedChunks(array $values): array
    {
        if ($values === []) {
            return [];
        }

        $chunks = [];
        $current = [];
        $bytes = 20;

        foreach ($values as $entry) {
            $entryBytes = strlen((string) json_encode($entry)) + 1;

            if ($current !== [] && $bytes + $entryBytes > self::MAX_PAYLOAD_BYTES) {
                $chunks[] = $current;
                $current = [];
                $bytes = 20;
            }

            $current[] = $entry;
            $bytes += $entryBytes;
        }

        $chunks[] = $current;

        return $chunks;
    }

    /**
     * @param  Collection<int, ChannelAriChange>  $changes
     */
    private function defer(ChannelProperty $channelProperty, Collection $changes, string $batchToken, ChannexRetryLater $exception): int
    {
        ChannelAriChange::query()
            ->whereKey($changes->pluck('id')->all())
            ->where('batch_token', $batchToken)
            ->update([
                'attempts' => DB::raw('attempts + 1'),
                'batch_token' => null,
                'claimed_at' => null,
            ]);

        $attempts = (int) $changes->max('attempts') + 1;
        $wait = min(self::MAX_BACKOFF, max($exception->retryAfter, 60 * 2 ** ($attempts - 1)));
        $channelProperty->update(['paused_until' => now()->addSeconds($wait), 'last_error' => $exception->getMessage()]);

        return $wait;
    }

    /**
     * @param  Collection<int, ChannelAriChange>  $changes
     */
    private function refuse(ChannelProperty $channelProperty, Collection $changes, string $batchToken, ChannexRequestFailed $exception): void
    {
        $message = $exception->errors === []
            ? $exception->getMessage()
            : $exception->getMessage().' '.json_encode($exception->errors, JSON_UNESCAPED_UNICODE);

        ChannelAriChange::query()
            ->whereKey($changes->pluck('id')->all())
            ->where('batch_token', $batchToken)
            ->update([
                'attempts' => DB::raw('attempts + 1'),
                'last_error' => $message,
                'batch_token' => null,
                'claimed_at' => null,
            ]);

        $channelProperty->update(['last_error' => $message]);
    }

    /**
     * @param  Collection<int, ChannelAriChange>  $changes
     */
    private function markSent(Collection $changes, string $batchToken, ?string $taskId): void
    {
        if ($changes->isEmpty()) {
            return;
        }

        ChannelAriChange::query()
            ->whereKey($changes->pluck('id')->all())
            ->where('batch_token', $batchToken)
            ->update([
                'sent_at' => now(),
                'task_id' => $taskId,
                'last_error' => null,
                'batch_token' => null,
                'claimed_at' => null,
            ]);
    }

    private function releaseClaim(int $channelPropertyId, string $batchToken): void
    {
        ChannelAriChange::query()
            ->where('channel_property_id', $channelPropertyId)
            ->where('batch_token', $batchToken)
            ->update(['batch_token' => null, 'claimed_at' => null]);
    }
}
