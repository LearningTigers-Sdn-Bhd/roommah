<?php

declare(strict_types=1);

namespace App\Actions\Guests;

use App\Enums\Guests\GuestBulkAction;
use App\Models\Guests\Guest;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

/**
 * Runs the single-guest action on each guest, so each keeps its own lock, transaction and audit entry. A refusal does
 * not stop the batch.
 */
final class BulkUpdateGuests
{
    public function __construct(
        private SetVip $setVip,
        private BlacklistGuest $blacklistGuest,
        private UnblacklistGuest $unblacklistGuest,
        private AnonymizeGuest $anonymizeGuest,
    ) {}

    /**
     * @param  Collection<int, Guest>  $guests  already scoped to the property
     * @return array{changed: list<int>, unchanged: list<int>, skipped: list<int>}
     */
    public function __invoke(User $actor, Collection $guests, GuestBulkAction $action, ?string $reason = null): array
    {
        $result = ['changed' => [], 'unchanged' => [], 'skipped' => []];

        foreach ($guests as $guest) {
            if ($guest->anonymized_at !== null) {
                $result['skipped'][] = $guest->id;

                continue;
            }

            $alreadyDone = match ($action) {
                GuestBulkAction::MarkVip => $guest->is_vip,
                GuestBulkAction::UnmarkVip => ! $guest->is_vip,
                GuestBulkAction::Blacklist => $guest->blacklisted_at !== null,
                GuestBulkAction::Unblacklist => $guest->blacklisted_at === null,
                GuestBulkAction::Anonymize => false,
            };

            $changed = ! $alreadyDone && match ($action) {
                GuestBulkAction::MarkVip => ($this->setVip)($actor, $guest, true),
                GuestBulkAction::UnmarkVip => ($this->setVip)($actor, $guest, false),
                GuestBulkAction::Blacklist => ($this->blacklistGuest)($actor, $guest, (string) $reason),
                GuestBulkAction::Unblacklist => ($this->unblacklistGuest)($actor, $guest),
                GuestBulkAction::Anonymize => ($this->anonymizeGuest)($actor, $guest),
            };

            $result[$changed ? 'changed' : ($alreadyDone ? 'unchanged' : 'skipped')][] = $guest->id;
        }

        return $result;
    }
}
