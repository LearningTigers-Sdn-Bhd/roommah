<?php

declare(strict_types=1);

namespace App\Services\Notifications;

use App\Enums\Notifications\MailStatus;
use App\Models\Notifications\MailEvent;
use App\Models\Property\Property;
use App\Support\SearchPattern;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

final class MailLogDirectory
{
    private const string TIME_ZONE = 'Asia/Kuala_Lumpur';

    /**
     * @return array{events: LengthAwarePaginator<int, MailEvent>, counts: array<string, int>}
     */
    public function paginate(
        int $perPage,
        ?string $search = null,
        ?MailStatus $status = null,
        ?int $propertyId = null,
        ?string $from = null,
        ?string $to = null,
        ?string $type = null,
    ): array {
        $query = MailEvent::query()
            ->when($search !== null && trim($search) !== '', function (Builder $query) use ($search): void {
                $trimmed = trim((string) $search);

                if (filter_var($trimmed, FILTER_VALIDATE_EMAIL) !== false) {
                    $query->where('recipient_hmac', MailEvent::recipientHmac($trimmed));

                    return;
                }

                $query->where('subject', 'ilike', SearchPattern::contains($trimmed));
            })
            ->when($propertyId !== null, static fn (Builder $query) => $query->where('property_id', $propertyId))
            ->when($from !== null, static fn (Builder $query) => $query->where('sent_at', '>=', CarbonImmutable::parse($from, self::TIME_ZONE)->startOfDay()->utc()))
            ->when($to !== null, static fn (Builder $query) => $query->where('sent_at', '<', CarbonImmutable::parse($to, self::TIME_ZONE)->addDay()->startOfDay()->utc()));

        if ($type === 'unspecified') {
            $query->whereNull('notification_type');
        } elseif ($type !== null) {
            $query->where('notification_type', $type);
        }

        $counts = $this->statusCounts(clone $query);
        $events = $query
            ->when($status !== null, static fn (Builder $query) => $query->where('status', $status->value))
            ->with(['property:id,code,name', 'actor:id,name'])
            ->orderByDesc('sent_at')
            ->orderByDesc('id')
            ->paginate($perPage, total: $status ? $counts[$status->value] : array_sum($counts))
            ->withQueryString();

        return ['events' => $events, 'counts' => $counts];
    }

    /** @return list<string|null> */
    public function notificationTypes(): array
    {
        return array_values(MailEvent::query()->distinct()->orderBy('notification_type')
            ->pluck('notification_type')
            ->map(static fn (?string $type): ?string => $type)
            ->all());
    }

    /**
     * @param  Builder<MailEvent>  $query
     * @return array<string, int>
     */
    private function statusCounts(Builder $query): array
    {
        $rows = $query
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $counts = [];

        foreach (MailStatus::cases() as $status) {
            $counts[$status->value] = (int) ($rows[$status->value] ?? 0);
        }

        return $counts;
    }

    /**
     * @return list<array{value: int, label: string}>
     */
    public function propertyOptions(): array
    {
        return array_values(
            Property::query()
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(static fn (Property $property): array => [
                    'value' => $property->id,
                    'label' => $property->name,
                ])
                ->all(),
        );
    }
}
