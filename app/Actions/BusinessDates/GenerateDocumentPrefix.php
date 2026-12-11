<?php

declare(strict_types=1);

namespace App\Actions\BusinessDates;

use App\Models\BusinessDates\PropertyDocumentPrefixHistory;
use App\Models\Property\Property;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class GenerateDocumentPrefix
{
    private const int MIN_LENGTH = 3;

    private const int MAX_LENGTH = 4;

    private const string FALLBACK = 'RMH';

    /**
     * Assign a unique document prefix built from the property's name.
     * Existing prefixes never change; retired prefixes stay in history.
     */
    public function __invoke(Property $property): string
    {
        if ($property->document_prefix !== null) {
            return $property->document_prefix;
        }

        return DB::transaction(function () use ($property): string {
            $locked = Property::query()->lockForUpdate()->findOrFail($property->id);

            if ($locked->document_prefix !== null) {
                return $locked->document_prefix;
            }

            $prefix = $this->uniquePrefix($this->base($locked->name));

            $locked->forceFill(['document_prefix' => $prefix])->save();

            PropertyDocumentPrefixHistory::query()->create([
                'property_id' => $locked->id,
                'prefix' => $prefix,
            ]);

            $property->forceFill(['document_prefix' => $prefix]);

            return $prefix;
        });
    }

    private function base(string $name): string
    {
        $cleaned = preg_replace('/[^A-Z\s]/', '', Str::ascii(Str::upper($name))) ?? '';
        $words = preg_split('/\s+/', trim($cleaned), -1, PREG_SPLIT_NO_EMPTY);

        if ($words === false || $words === []) {
            return self::FALLBACK;
        }

        $base = match (true) {
            count($words) >= self::MIN_LENGTH => Str::substr(
                implode('', array_map(static fn (string $word): string => $word[0], $words)),
                0,
                self::MAX_LENGTH,
            ),
            count($words) === 2 => $words[0][0].($words[0][1] ?? $words[1][1] ?? 'X').$words[1][0],
            default => Str::substr($words[0], 0, self::MAX_LENGTH),
        };

        return Str::padRight($base, self::MIN_LENGTH, 'X');
    }

    private function uniquePrefix(string $base): string
    {
        $candidate = $base;

        for ($suffix = 2; $this->isTaken($candidate); $suffix++) {
            $candidate = $base.$suffix;
        }

        return $candidate;
    }

    private function isTaken(string $prefix): bool
    {
        return Property::query()->where('document_prefix', $prefix)->exists()
            || PropertyDocumentPrefixHistory::query()->where('prefix', $prefix)->exists();
    }
}
