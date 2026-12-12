<?php

declare(strict_types=1);

namespace App\Actions\Guests;

use App\Models\Guests\Guest;
use App\Models\Guests\Tag;
use Illuminate\Database\QueryException;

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
        $tagIds = [];
        $seen = [];

        foreach ($names as $name) {
            $name = trim($name);

            if ($name === '') {
                continue;
            }

            $lower = mb_strtolower($name);

            if (isset($seen[$lower])) {
                continue;
            }

            $seen[$lower] = true;
            $tag = $this->findOrCreate($guest->property_id, $name, $lower);
            $tagIds[] = $tag->id;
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

        try {
            $tag = new Tag(['name' => $name]);
            $tag->property_id = $propertyId;
            $tag->save();

            return $tag;
        } catch (QueryException $exception) {
            if ($exception->getCode() !== '23505') {
                throw $exception;
            }

            return Tag::query()
                ->where('property_id', $propertyId)
                ->whereRaw('lower(name) = ?', [$lower])
                ->firstOrFail();
        }
    }
}
