<?php

declare(strict_types=1);

namespace App\Data\FrontDesk;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class UnitUndoPreviewData extends Data
{
    /**
     * @param  list<string>  $reopens
     */
    public function __construct(
        public bool $allowed,
        public ?string $error,
        public array $reopens = [],
        public int $postedLines = 0,
        public int $payments = 0,
    ) {}

    public static function refused(string $error): self
    {
        return new self(false, $error);
    }
}
