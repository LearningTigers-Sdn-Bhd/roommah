<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Data\Reports\ArrayReportRow;
use App\Data\Reports\ReportRow;
use Countable;
use IteratorAggregate;
use RuntimeException;
use SplTempFileObject;
use Traversable;

/**
 * Keep only offsets and sort values in memory. PHP spills the data to an automatically removed temporary file
 * after 2 MiB. Both totals and downloads read the same snapshot without running the database query twice.
 *
 * @implements IteratorAggregate<int, ReportRow>
 */
final class SpreadsheetRows implements Countable, IteratorAggregate
{
    private SplTempFileObject $file;

    /** @var list<int> */
    private array $offsets;

    /** @param iterable<ReportRow> $rows */
    public function __construct(iterable $rows, string $sort)
    {
        $this->file = new SplTempFileObject;
        $key = ltrim($sort, '-');
        $descending = str_starts_with($sort, '-');
        $index = [];

        foreach ($rows as $row) {
            $values = $row->values();
            $line = json_encode([$row->key, $values], JSON_THROW_ON_ERROR)."\n";
            $offset = $this->file->ftell();
            if ($offset === false || $this->file->fwrite($line) !== strlen($line)) {
                throw new RuntimeException('Could not store the report row.');
            }
            $index[$offset] = $values[$key] ?? '';
        }

        uasort($index, static fn ($a, $b): int => ReportPage::compare($a, $b, $descending));
        $this->offsets = array_keys($index);
    }

    public function count(): int
    {
        return count($this->offsets);
    }

    public function getIterator(): Traversable
    {
        foreach ($this->offsets as $offset) {
            if ($this->file->fseek($offset) !== 0) {
                throw new RuntimeException('Could not read the report row.');
            }
            [$key, $values] = json_decode($this->file->fgets(), true, flags: JSON_THROW_ON_ERROR);
            yield new ArrayReportRow($key, [], $values);
        }
    }
}
