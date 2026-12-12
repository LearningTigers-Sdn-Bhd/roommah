<?php

declare(strict_types=1);

namespace App\Actions\Folio;

use App\Models\Folio\FolioLine;
use App\Models\Folio\FolioRoutingRule;

/**
 * Result of moving posted charges and/or creating future routing rules.
 */
final readonly class MoveChargesResult
{
    /**
     * @param  list<FolioLine>  $copiedLines
     * @param  list<FolioRoutingRule>  $createdRules
     */
    private function __construct(
        public array $copiedLines,
        public array $createdRules,
        public ?string $refusal,
        public ?string $message = null,
    ) {}

    /**
     * @param  list<FolioLine>  $copiedLines
     * @param  list<FolioRoutingRule>  $createdRules
     */
    public static function moved(array $copiedLines, array $createdRules = []): self
    {
        return new self($copiedLines, $createdRules, null);
    }

    public static function refused(string $refusal, ?string $message = null): self
    {
        return new self([], [], $refusal, $message);
    }

    public function isRefused(): bool
    {
        return $this->refusal !== null;
    }
}
