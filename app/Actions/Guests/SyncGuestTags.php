<?php

declare(strict_types=1);

namespace App\Actions\Guests;

use App\Models\Guests\Guest;
use App\Models\Guests\Tag;
use Illuminate\Support\Facades\DB;

final class SyncGuestTags
{
    /**
     * Replace the guest's tags with the given names. A name that matches an existing tag of the property,
     * ignoring case, reuses it; any other name creates a tag.
     *
     * @param  list<string>  $names
     */
    public function __invoke(Guest $guest, array $names): void
    {
        $unique = [];
        foreach ($names as $name) {
            $name = trim($name);
            if ($name !== '') {
                $unique[mb_strtolower($name)] ??= $name;
            }
        }

        // Acquire unique-index entries in the same order when staff save overlapping tag sets.
        ksort($unique, SORT_STRING);
        $tagIds = [];
        foreach ($unique as $name) {
            $tagIds[] = $this->findOrCreate($guest->property_id, $name, mb_strtolower($name))->id;
        }

        $guest->tags()->sync($tagIds);
    }

    private function findOrCreate(int $propertyId, string $name, string $lower): Tag
    {
        $existing = Tag::query()
            ->where('property_id', $propertyId)
            ->whereRaw('lower(name) = ?', [$lower])
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        DB::table('tags')->insertOrIgnore([
            'property_id' => $propertyId,
            'name' => $name,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return Tag::query()->where('property_id', $propertyId)->whereRaw('lower(name) = ?', [$lower])->firstOrFail();
    }
}
