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
    public const int PER_PAGE = 25;

    /**
     * @return LengthAwarePaginator<int, MailEvent>
     */
    public function paginate(
        ?string $search = null,
        ?MailStatus $status = null,
        ?int $propertyId = null,
        ?string $from = null,
        ?string $to = null,
    ): LengthAwarePaginator {
        return MailEvent::query()
            ->when($search !== null && trim($search) !== '', function (Builder $query) use ($search): void {
                $trimmed = trim((string) $search);

                if (filter_var($trimmed, FILTER_VALIDATE_EMAIL) !== false) {
                    $query->where('recipient_hmac', MailEvent::recipientHmac($trimmed));

                    return;
                }

                $query->where('subject', 'ilike', SearchPattern::contains($trimmed));
            })
            ->when($status !== null, static fn (Builder $query) => $query->where('status', $status->value))
            ->when($propertyId !== null, static fn (Builder $query) => $query->where('property_id', $propertyId))
            ->when($from !== null, static fn (Builder $query) => $query->where('sent_at', '>=', CarbonImmutable::createFromFormat('Y-m-d', $from)?->startOfDay()))
            ->when($to !== null, static fn (Builder $query) => $query->where('sent_at', '<=', CarbonImmutable::createFromFormat('Y-m-d', $to)?->endOfDay()))
            ->with(['property:id,code,name', 'actor:id,name'])
            ->orderByDesc('sent_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();
    }

    /**
     * @return array<string, int>
     */
    public function statusCounts(): array
    {
        $rows = MailEvent::query()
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
