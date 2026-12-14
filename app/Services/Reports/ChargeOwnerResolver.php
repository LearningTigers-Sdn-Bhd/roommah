<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Models\Folio\FolioLine;
use Illuminate\Support\Collection;

/**
 * Finds the owner line of every folio line for the charge register. A line with no parent is its own owner; a line
 * with a parent belongs to its parent's owner; the reversal of a child belongs to the owner of the line it reverses;
 * and an adjustment that carries tax children (a later discount) is its own owner. The walk stops after four steps, and
 * a line is never dropped.
 */
final class ChargeOwnerResolver
{
    /** @var array<int, FolioLine> */
    private array $lines = [];

    /** @var array<int, int> */
    private array $owners = [];

    /**
     * @param  Collection<int, FolioLine>  $lines  The lines of the range plus every parent and reversed line they point at.
     */
    public function __construct(Collection $lines)
    {
        foreach ($lines as $line) {
            $this->lines[$line->id] = $line;
        }
    }

    public function ownerOf(FolioLine $line): FolioLine
    {
        return $this->lines[$this->ownerId($line->id, 0)] ?? $line;
    }

    /**
     * The ids a first read must also load: every parent and reversed line, up to four steps up.
     *
     * @param  Collection<int, FolioLine>  $lines
     * @return list<int>
     */
    public static function referencedIds(Collection $lines): array
    {
        $ids = [];

        foreach ($lines as $line) {
            foreach ([$line->parent_line_id, $line->reversal_of_id] as $id) {
                if ($id !== null) {
                    $ids[$id] = true;
                }
            }
        }

        return array_keys($ids);
    }

    private function ownerId(int $lineId, int $depth): int
    {
        if (isset($this->owners[$lineId])) {
            return $this->owners[$lineId];
        }

        $line = $this->lines[$lineId] ?? null;

        if ($line === null || $depth > 4) {
            return $lineId;
        }

        $owner = match (true) {
            $line->parent_line_id !== null => $this->ownerId($line->parent_line_id, $depth + 1),
            $line->reversal_of_id !== null && $this->isChild($line->reversal_of_id) => $this->ownerId($line->reversal_of_id, $depth + 1),
            $this->hasTaxChildren($line->id) => $line->id,
            default => $line->id,
        };

        return $this->owners[$lineId] = $owner;
    }

    private function isChild(int $lineId): bool
    {
        $line = $this->lines[$lineId] ?? null;

        return $line !== null && $line->parent_line_id !== null;
    }

    private function hasTaxChildren(int $lineId): bool
    {
        foreach ($this->lines as $candidate) {
            if ($candidate->parent_line_id === $lineId && $candidate->kind->value === 'tax') {
                return true;
            }
        }

        return false;
    }
}
