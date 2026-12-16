<?php

declare(strict_types=1);

namespace App\Services\Platform;

use App\Enums\Accounts\SignInResult;
use App\Models\Accounts\SignInEvent;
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
    public const int PER_PAGE = 25;

    public const string TIME_ZONE = 'Asia/Kuala_Lumpur';

    /**
     * @return LengthAwarePaginator<int, SignInEvent>
     */
    public function paginate(?string $search, ?SignInResult $result, ?string $from, ?string $to): LengthAwarePaginator
    {
        return SignInEvent::query()
            ->when($search !== null, fn (Builder $query) => $this->search($query, $search))
            ->when($result !== null, static fn (Builder $query) => $query->where('result', $result->value))
            ->when($from !== null, static fn (Builder $query) => $query->where('occurred_at', '>=', CarbonImmutable::parse($from, self::TIME_ZONE)->startOfDay()->utc()))
            ->when($to !== null, static fn (Builder $query) => $query->where('occurred_at', '<=', CarbonImmutable::parse($to, self::TIME_ZONE)->endOfDay()->utc()))
            ->with('user:id,name,email,is_admin')
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();
    }

    /**
     * @return array<string, int> Every result is present, with zero when it has no rows.
     */
    public function resultCounts(): array
    {
        $rows = SignInEvent::query()->selectRaw('result, count(*) as total')->groupBy('result')->pluck('total', 'result');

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
