<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Enums\Guests\IdentityDocumentType;
use App\Enums\Staff\PermissionEnum;
use App\Models\Guests\GuestIdentityDocument;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The identity document shown for a guest in the legal reports: the guest's latest document, a Passport before any
 * other type, then the newest. The documents are picked from their plain columns with one query and only the picked
 * ones are loaded (and decrypted) with a second, so a selected-row export decrypts only the selected rows.
 *
 * A user without `guests.view-documents` gets the masked number (`•••• 4567`); the report decides that once and passes
 * it in, so a row never carries a number the user may not see.
 */
final class GuestIdentities
{
    public const string SEPARATOR = ' · ';

    /**
     * @param  list<int>  $guestIds  Guests of one property.
     * @return array<int, array{type: string, number: string}> By guest id; a guest with no document has no entry.
     */
    public function partsForGuests(array $guestIds, bool $full): array
    {
        $guestIds = array_values(array_unique(array_map(intval(...), $guestIds)));

        if ($guestIds === []) {
            return [];
        }

        $chosen = DB::table('guest_identity_documents')
            ->whereIn('guest_id', $guestIds)
            ->get(['id', 'guest_id', 'type', 'created_at'])
            ->sort(static fn (object $a, object $b): int => [(int) ($b->type === IdentityDocumentType::Passport->value), (string) $b->created_at, $b->id] <=> [(int) ($a->type === IdentityDocumentType::Passport->value), (string) $a->created_at, $a->id])
            ->unique('guest_id')
            ->pluck('id');

        return GuestIdentityDocument::query()
            ->whereIn('id', $chosen)
            ->get()
            ->mapWithKeys(static fn (GuestIdentityDocument $document): array => [
                $document->guest_id => [
                    'type' => $document->type->label(),
                    'number' => $full ? $document->formattedNumber() : $document->maskedNumber(),
                ],
            ])
            ->all();
    }

    /**
     * Whether the signed-in user sees full identity numbers.
     */
    public function canSeeFullNumbers(User $user): bool
    {
        return $user->can(PermissionEnum::GuestsViewDocuments->value);
    }

    /**
     * @param  array{type: string, number: string}|null  $parts
     */
    public static function text(?array $parts): string
    {
        return $parts === null ? '' : $parts['type'].self::SEPARATOR.$parts['number'];
    }
}
