<?php

declare(strict_types=1);

namespace App\Actions\Guests;

use App\Models\Guests\Guest;
use App\Models\Guests\GuestNote;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class AddGuestNote
{
    /**
     * Add an internal note to the guest. Notes cannot be edited or deleted.
     * Returns null when the guest was merged into another guest or anonymized.
     */
    public function __invoke(User $actor, Guest $guest, string $body): ?GuestNote
    {
        return DB::transaction(static function () use ($actor, $guest, $body): ?GuestNote {
            $locked = Guest::query()->lockForUpdate()->findOrFail($guest->id);

            if ($locked->merged_into_id !== null || $locked->anonymized_at !== null) {
                return null;
            }

            $note = new GuestNote(['body' => $body]);
            $note->guest_id = $locked->id;
            $note->author_id = $actor->id;
            $note->save();

            return $note;
        });
    }
}
