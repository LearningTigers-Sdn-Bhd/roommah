<?php

declare(strict_types=1);

namespace App\Data\Reservations;

final readonly class ArrivalImportPreviewData
{
    /**
     * @param  list<ArrivalImportRowData>  $rows
     * @param  list<array{group_no: string, row_count: int, guest: string, imports: bool}>  $groups
     * @param  list<string>  $dependencies
     */
    public function __construct(
        public string $format,
        public array $rows,
        public array $groups,
        public int $importableCount,
        public int $skippedCount,
        public int $alreadyImportedCount,
        public int $problemCount,
        public int $blockedDependencyCount,
        public array $dependencies,
    ) {}

    public function canImport(): bool
    {
        return $this->importableCount > 0
            && $this->problemCount === 0
            && $this->blockedDependencyCount === 0;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'format' => $this->format,
            'can_import' => $this->canImport(),
            'importable_count' => $this->importableCount,
            'skipped_count' => $this->skippedCount,
            'already_imported_count' => $this->alreadyImportedCount,
            'problem_count' => $this->problemCount,
            'blocked_dependency_count' => $this->blockedDependencyCount,
            'dependencies' => $this->dependencies,
            'groups' => $this->groups,
            'rows' => array_map(static fn (ArrivalImportRowData $row): array => $row->toArray(), $this->rows),
        ];
    }
}
