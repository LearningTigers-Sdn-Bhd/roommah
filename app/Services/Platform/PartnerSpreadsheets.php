<?php

declare(strict_types=1);

namespace App\Services\Platform;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\SimpleExcel\SimpleExcelReader;
use Throwable;

/** The bulk add file and its empty template. */
final class PartnerSpreadsheets
{
    public const int MAX_ROWS = 100;

    private const array COLUMNS = ['partner_name', 'user_name', 'email'];

    /** @return list<array{partner_name: string, name: string, email: string}> */
    public function read(UploadedFile $file): array
    {
        $type = Str::lower($file->getClientOriginalExtension()) === 'xlsx' ? 'xlsx' : 'csv';

        try {
            $reader = SimpleExcelReader::create((string) $file->getRealPath(), $type)
                ->formatHeadersUsing(static fn (string $header): string => Str::snake(Str::lower(trim($header, " \t\u{FEFF}"))))
                ->trimValues();
            $headers = $reader->getHeaders() ?? [];
            $rows = array_values($reader->getRows()->take(self::MAX_ROWS + 1)->map(static fn (array $row): array => [
                'partner_name' => (string) ($row['partner_name'] ?? ''),
                'name' => (string) ($row['user_name'] ?? ''),
                'email' => Str::lower((string) ($row['email'] ?? '')),
            ])->reject(static fn (array $row): bool => implode('', $row) === '')->all());
        } catch (Throwable) {
            throw $this->refused(__('The file could not be read. Save it as CSV or XLSX and try again.'));
        }

        if (array_diff(self::COLUMNS, $headers) !== []) {
            throw $this->refused(__('The first row needs the columns partner name, user name and email.'));
        }

        if (count($rows) > self::MAX_ROWS) {
            throw $this->refused(__('The file has more than :max rows. Split it and try again.', ['max' => self::MAX_ROWS]));
        }

        return $rows;
    }

    public function template(): string
    {
        return implode(',', self::COLUMNS)."\n";
    }

    private function refused(string $message): ValidationException
    {
        return ValidationException::withMessages(['file' => $message]);
    }
}
