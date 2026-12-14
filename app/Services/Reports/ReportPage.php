<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Data\Reports\ReportRow;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * Sorts and pages the full row list of a report on the server. The sort name is a column key, which is also a property
 * of the row; a row with no value in the sort column comes last, in either direction. The exports call `sort()` too, so
 * they always match the table.
 */
final class ReportPage
{
    public const int PER_PAGE = 25;

    /**
     * @param  list<ReportRow>  $rows
     * @param  list<string>  $columnKeys  The sort names that are allowed: the visible columns.
     * @return array{0: LengthAwarePaginator<int, ReportRow>, 1: string} The page and the sort that was used
     */
    public function paginate(array $rows, string $sort, string $defaultSort, array $columnKeys, int $page, string $path, bool $fixedOrder = false): array
    {
        [$sorted, $sort] = $this->sort($rows, $sort, $defaultSort, $columnKeys, $fixedOrder);

        $paginator = new LengthAwarePaginator(
            Collection::make($sorted)->forPage($page, self::PER_PAGE)->values()->all(),
            count($sorted),
            self::PER_PAGE,
            max(1, $page),
            ['path' => $path],
        );

        return [$paginator, $sort];
    }

    /**
     * @param  list<ReportRow>  $rows
     * @param  list<string>  $columnKeys
     * @return array{0: list<ReportRow>, 1: string}
     */
    public function sort(array $rows, string $sort, string $defaultSort, array $columnKeys, bool $fixedOrder = false): array
    {
        if ($fixedOrder) {
            return [$rows, $defaultSort];
        }

        $descending = str_starts_with($sort, '-');
        $key = ltrim($sort, '-');

        if (! in_array($key, $columnKeys, true)) {
            $sort = $defaultSort;
            $descending = str_starts_with($sort, '-');
            $key = ltrim($sort, '-');
        }

        $filled = [];
        $blank = [];

        foreach ($rows as $row) {
            if (($row->values()[$key] ?? '') === '') {
                $blank[] = $row;
            } else {
                $filled[] = $row;
            }
        }

        $direction = $descending ? -1 : 1;

        usort($filled, static fn (ReportRow $a, ReportRow $b): int => $direction * (self::sortValue($a, $key) <=> self::sortValue($b, $key)));

        return [[...$filled, ...$blank], $sort];
    }

    private static function sortValue(ReportRow $row, string $key): float|int|string
    {
        $value = $row->values()[$key] ?? '';

        return match (true) {
            is_int($value) => $value,
            is_float($value) => $value,
            is_numeric($value) => (float) $value,
            default => mb_strtolower((string) $value),
        };
    }
}
