<?php

declare(strict_types=1);

namespace App\Services\BusinessDates;

use App\Enums\BusinessDates\DocumentType;

final class DocumentReference
{
    public function format(string $prefix, int $year, DocumentType $type, int $number): string
    {
        $yy = str_pad((string) ($year % 100), 2, '0', STR_PAD_LEFT);
        $seq = str_pad((string) $number, 5, '0', STR_PAD_LEFT);

        return sprintf('%s-%s%d%s', $prefix, $yy, $type->code(), $seq);
    }
}
