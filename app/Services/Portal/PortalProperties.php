<?php

declare(strict_types=1);

namespace App\Services\Portal;

use App\Enums\Companies\CompanyUserStatus;
use App\Enums\Property\PropertyStatus;
use App\Models\Companies\CompanyUser;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * The properties and invitations of one company login, read in a fixed number of queries.
 */
final class PortalProperties
{
    /**
     * @return Collection<int, CompanyUser>
     */
    public function links(User $user): Collection
    {
        return CompanyUser::query()
            ->where('user_id', $user->id)
            ->whereIn('status', [CompanyUserStatus::Active->value, CompanyUserStatus::Pending->value])
            ->with(['company:id,name,status,property_id', 'property:id,code,name,status'])
            ->orderBy('id')
            ->get();
    }

    /**
     * @return list<array{property_code: string, property_name: string, company_name: string, status: string, link_id: int}>
     */
    public function invitations(User $user): array
    {
        return array_values($this->links($user)
            ->where('status', CompanyUserStatus::Pending)
            ->map(static fn (CompanyUser $link): array => [
                'link_id' => $link->id,
                'property_code' => (string) $link->property?->code,
                'property_name' => (string) $link->property?->name,
                'company_name' => (string) $link->company?->name,
                'status' => $link->status->value,
            ])
            ->values()
            ->all());
    }

    /**
     * @return list<array{property_code: string, property_name: string, company_name: string, open: bool, note: string|null}>
     */
    public function properties(User $user): array
    {
        return array_values($this->links($user)
            ->where('status', CompanyUserStatus::Active)
            ->map(function (CompanyUser $link): array {
                $live = $link->property?->status === PropertyStatus::Live;

                return [
                    'property_code' => (string) $link->property?->code,
                    'property_name' => (string) $link->property?->name,
                    'company_name' => (string) $link->company?->name,
                    'open' => $live,
                    'note' => $live ? null : (string) __('Not open yet'),
                ];
            })
            ->values()
            ->all());
    }

    public function firstActivePropertyCode(User $user): ?string
    {
        $link = $this->links($user)
            ->first(static fn (CompanyUser $link): bool => $link->status === CompanyUserStatus::Active
                && $link->property?->status === PropertyStatus::Live);

        return $link?->property?->code;
    }

    public function businessDateNote(CarbonImmutable $businessDate): string
    {
        return $businessDate->format('j M Y');
    }
}
