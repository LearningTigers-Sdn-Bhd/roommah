<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Data\Reports\ReportRow;
use Brick\Math\BigDecimal;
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

        $sort = self::resolveSort($sort, $defaultSort, $columnKeys);
        $key = ltrim($sort, '-');
        $descending = str_starts_with($sort, '-');

        usort($rows, static fn (ReportRow $a, ReportRow $b): int => self::compare($a->values()[$key] ?? '', $b->values()[$key] ?? '', $descending));

        return [$rows, $sort];
    }

    /** @param list<string> $columnKeys */
    public static function resolveSort(string $sort, string $defaultSort, array $columnKeys): string
    {
        return in_array(ltrim($sort, '-'), $columnKeys, true) ? $sort : $defaultSort;
    }

    public static function compare(int|float|string $left, int|float|string $right, bool $descending): int
    {
        if ($left === '' || $right === '') {
            return ($left === '') <=> ($right === '');
        }

        if ($descending) {
            [$left, $right] = [$right, $left];
        }

        if (preg_match('/^-?\d+(?:\.\d+)?$/D', (string) $left) && preg_match('/^-?\d+(?:\.\d+)?$/D', (string) $right)) {
            return BigDecimal::of((string) $left)->compareTo((string) $right);
        }

        return strcmp(mb_strtolower((string) $left), mb_strtolower((string) $right));
    }
}
