<?php

declare(strict_types=1);

namespace App\Services\Reservations;

use App\Exceptions\ActionRefused;
use App\Support\SpreadsheetCell;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/**
 * Reads an uploaded arrival CSV file (Roommah template CSV or eZee Arrival List CSV) into canonical raw rows.
 * Rejects unsupported extensions, malformed files, missing headers, empty files, and files over MAX_ROWS.
 */
final class ArrivalImportReader
{
    public const int MAX_ROWS = 300;

    /** @var list<string> */
    public const array SUPPORTED_FORMATS = ['roommah_csv', 'ezee_csv'];

    /** @var list<string> */
    private const array TEMPLATE_HEADERS = [
        'res_no', 'guest', 'room', 'room_type', 'arrival', 'departure',
        'adults', 'children', 'total', 'deposit', 'company', 'source',
        'status', 'boat_in', 'boat_out', 'notes',
    ];

    /** @var list<string> */
    private const array REQUIRED_HEADERS = ['res_no', 'guest', 'arrival', 'departure', 'total'];

    /** @var array<string, string> */
    private const array EZEE_HEADER_MAP = [
        'res. no.' => 'res_no',
        'res no' => 'res_no',
        'res. no' => 'res_no',
        'guest' => 'guest',
        'guest name' => 'guest',
        'room' => 'ezee_room',
        'arrival' => 'arrival',
        'departure' => 'departure',
        'pax' => 'pax',
        'total' => 'total',
        'deposit' => 'deposit',
        'company' => 'company',
        'source' => 'source',
        'status' => 'status',
        'remarks' => 'notes',
        'notes' => 'notes',
    ];

    /**
     * @return array{format: string, rows: list<array<string, string|int>>}
     */
    public function read(UploadedFile|string $file): array
    {
        $path = $file instanceof UploadedFile ? $file->getRealPath() : $file;
        $originalName = $file instanceof UploadedFile ? $file->getClientOriginalName() : basename($file);

        if ($path === false || ! is_file($path) || ! is_readable($path)) {
            throw ActionRefused::because('The uploaded arrival file could not be read.', 'invalid_file');
        }

        $extension = Str::lower((string) pathinfo($originalName, PATHINFO_EXTENSION));

        if ($extension !== '' && ! in_array($extension, ['csv', 'txt'], true)) {
            throw ActionRefused::because(
                'Only CSV arrival files (.csv) are supported right now. Export the sheet as CSV and try again.',
                'unsupported_format',
            );
        }

        $handle = fopen($path, 'rb');

        if ($handle === false) {
            throw ActionRefused::because('The uploaded arrival file could not be opened.', 'invalid_file');
        }

        try {
            $rawLines = $this->readCsvLines($handle);
        } finally {
            fclose($handle);
        }

        if ($rawLines === []) {
            throw ActionRefused::because('The arrival file is empty.', 'empty_file');
        }

        [$format, $headerIndex, $columnMap] = $this->detectFormat($rawLines);
        $rows = $this->extractRows($rawLines, $headerIndex, $columnMap, $format);

        if ($rows === []) {
            throw ActionRefused::because('The arrival file has headers but no booking rows.', 'empty_file');
        }

        if (count($rows) > self::MAX_ROWS) {
            throw ActionRefused::because(
                sprintf('The arrival file has %d rows. Split it into files of %d rows or fewer.', count($rows), self::MAX_ROWS),
                'too_many_rows',
            );
        }

        return ['format' => $format, 'rows' => $rows];
    }

    public function templateCsv(): string
    {
        $handle = fopen('php://temp', 'r+b');

        if ($handle === false) {
            return implode(',', self::TEMPLATE_HEADERS)."\n";
        }

        fputcsv($handle, self::TEMPLATE_HEADERS, ',', '"', '');
        fputcsv($handle, array_map(SpreadsheetCell::safe(...), [
            'RES1001-1', 'Jane Doe', '101', 'Deluxe', '2026-06-10', '2026-06-12',
            '2', '0', '400.00', '', '', 'Phone', 'confirmed', '', '', 'Late arrival',
        ]), ',', '"', '');
        rewind($handle);
        $csv = (string) stream_get_contents($handle);
        fclose($handle);

        return $csv;
    }

    /**
     * @param  resource  $handle
     * @return list<array{line: int, cells: list<string>}>
     */
    private function readCsvLines($handle): array
    {
        $lines = [];
        $lineNumber = 0;

        while (($cells = fgetcsv($handle, 0, ',', '"', '')) !== false) {
            $lineNumber++;

            if ($lineNumber === 1 && isset($cells[0])) {
                $cells[0] = ltrim((string) $cells[0], "\xEF\xBB\xBF");
            }

            $trimmed = array_map(static fn (?string $cell): string => trim((string) $cell), $cells);

            if (array_all($trimmed, static fn (string $cell): bool => $cell === '')) {
                continue;
            }

            $lines[] = ['line' => $lineNumber, 'cells' => $trimmed];
        }

        return $lines;
    }

    /**
     * @param  list<array{line: int, cells: list<string>}>  $rawLines
     * @return array{0: string, 1: int, 2: array<int, string>}
     */
    private function detectFormat(array $rawLines): array
    {
        foreach ($rawLines as $index => $entry) {
            $normalized = array_map(static fn (string $cell): string => Str::lower(Str::squish($cell)), $entry['cells']);

            if ($this->hasAll($normalized, self::REQUIRED_HEADERS)) {
                $map = [];

                foreach ($normalized as $col => $header) {
                    if ($header !== '') {
                        $map[$col] = $header;
                    }
                }

                return ['roommah_csv', $index, $map];
            }

            $ezeeMap = [];

            foreach ($normalized as $col => $header) {
                if (isset(self::EZEE_HEADER_MAP[$header])) {
                    $ezeeMap[$col] = self::EZEE_HEADER_MAP[$header];
                }
            }

            if ($this->hasAll(array_values($ezeeMap), ['res_no', 'guest', 'arrival', 'departure'])) {
                return ['ezee_csv', $index, $ezeeMap];
            }
        }

        throw ActionRefused::because(
            'Could not find required arrival columns (res_no, guest, arrival, departure, total). Download the CSV template and try again.',
            'missing_headers',
        );
    }

    /**
     * @param  list<array{line: int, cells: list<string>}>  $rawLines
     * @param  array<int, string>  $columnMap
     * @return list<array<string, string|int>>
     */
    private function extractRows(array $rawLines, int $headerIndex, array $columnMap, string $format): array
    {
        $rows = [];

        for ($i = $headerIndex + 1, $total = count($rawLines); $i < $total; $i++) {
            $entry = $rawLines[$i];
            $row = ['line' => $entry['line']];

            foreach ($columnMap as $col => $key) {
                $row[$key] = $entry['cells'][$col] ?? '';
            }

            if ($format === 'ezee_csv') {
                $row = $this->normalizeEzeeRow($row);
            }

            if (($row['res_no'] ?? '') === '' && ($row['guest'] ?? '') === '') {
                continue;
            }

            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * @param  array<string, string|int>  $row
     * @return array<string, string|int>
     */
    private function normalizeEzeeRow(array $row): array
    {
        if (isset($row['pax']) && is_string($row['pax']) && $row['pax'] !== '') {
            $parts = explode('/', $row['pax']);
            $row['adults'] = trim($parts[0]);
            $row['children'] = trim($parts[1] ?? '0');
        }

        if (isset($row['ezee_room']) && is_string($row['ezee_room']) && $row['ezee_room'] !== '') {
            if (str_contains($row['ezee_room'], ' - ')) {
                [$type, $room] = explode(' - ', $row['ezee_room'], 2);
                $row['room_type'] = trim($type);
                $row['room'] = trim($room);
            } else {
                $row['room_type'] = trim($row['ezee_room']);
            }
        }

        return $row;
    }

    /**
     * @param  list<string>  $haystack
     * @param  list<string>  $needles
     */
    private function hasAll(array $haystack, array $needles): bool
    {
        return array_all($needles, static fn (string $needle): bool => in_array($needle, $haystack, true));
    }
}
