<?php

declare(strict_types=1);

namespace App\Services\Onboarding;

use App\Data\Onboarding\AdminSignInEventData;
use App\Enums\Accounts\SignInResult;
use App\Models\Accounts\SignInEvent;
use App\Models\Property\Property;
use App\Support\SearchPattern;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;

/**
 * Reads the sign-in log for the admin page. Dates in the filters are Malaysia time; rows are stored in UTC.
 */
final class SignInLogDirectory
{
    public const string TIME_ZONE = 'Asia/Kuala_Lumpur';

    /** The relations {@see AdminSignInEventData::fromModel()} reads. */
    public const array RELATIONS = [
        'user:id,name,email,is_admin',
        'user.partner:id,user_id,name',
        'user.memberships:id,user_id,property_id,deactivated_at',
        'user.memberships.property:id,name',
    ];

    /**
     * The properties the property filter offers, by name.
     *
     * @return list<array{value: int, label: string}>
     */
    public function propertyOptions(): array
    {
        return array_values(Property::query()->orderBy('name')->get(['id', 'name'])
            ->map(static fn (Property $property): array => ['value' => $property->id, 'label' => $property->name])
            ->all());
    }

    /**
     * @return array{events: LengthAwarePaginator<int, SignInEvent>, counts: array<string, int>}
     */
    public function paginate(?string $search, ?SignInResult $result, ?int $propertyId, ?string $from, ?string $to, bool $oldestFirst, int $perPage): array
    {
        $query = SignInEvent::query()
            ->when($search !== null, fn (Builder $query) => $this->search($query, $search))
            ->when($propertyId !== null, static fn (Builder $query) => $query->whereHas('user.memberships', static fn (Builder $membership) => $membership->where('property_id', $propertyId)))
            ->when($from !== null, static fn (Builder $query) => $query->where('occurred_at', '>=', CarbonImmutable::parse($from, self::TIME_ZONE)->startOfDay()->utc()))
            ->when($to !== null, static fn (Builder $query) => $query->where('occurred_at', '<', CarbonImmutable::parse($to, self::TIME_ZONE)->addDay()->startOfDay()->utc()));

        $counts = $this->resultCounts(clone $query);
        $events = $query
            ->when($result !== null, static fn (Builder $query) => $query->where('result', $result->value))
            ->with(self::RELATIONS)
            ->orderBy('occurred_at', $oldestFirst ? 'asc' : 'desc')
            ->orderBy('id', $oldestFirst ? 'asc' : 'desc')
            ->paginate($perPage, total: $result ? $counts[$result->value] : array_sum($counts))
            ->withQueryString();

        return ['events' => $events, 'counts' => $counts];
    }

    /**
     * @param  Builder<SignInEvent>  $query
     * @return array<string, int> Every result is present, with zero when it has no rows.
     */
    private function resultCounts(Builder $query): array
    {
        $rows = $query->selectRaw('result, count(*) as total')->groupBy('result')->pluck('total', 'result');

        $counts = [];
        foreach (SignInResult::cases() as $result) {
            $counts[$result->value] = (int) ($rows[$result->value] ?? 0);
        }

        return $counts;
    }

    /**
     * An IP address matches exactly (by its hash), an email matches the account email exactly, anything else matches
     * part of the account name.
     *
     * @param  Builder<SignInEvent>  $query
     */
    private function search(Builder $query, string $search): void
    {
        if (filter_var($search, FILTER_VALIDATE_IP) !== false) {
            $query->where('ip_address_hash', SignInEvent::hashIp($search));

            return;
        }

        if (filter_var($search, FILTER_VALIDATE_EMAIL) !== false) {
            $query->whereHas('user', fn (Builder $user) => $user->where('email', Str::lower($search)));

            return;
        }

        $query->whereHas('user', fn (Builder $user) => $user->where('name', 'ilike', SearchPattern::contains($search)));
    }
}
