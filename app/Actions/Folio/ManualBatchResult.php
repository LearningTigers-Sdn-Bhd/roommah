<?php

declare(strict_types=1);

namespace App\Actions\Folio;

use App\Enums\Folio\ManualRowType;
use App\Models\Folio\FolioManualBatch;

/**
 * Result of posting a manual folio batch.
 */
final readonly class ManualBatchResult
{
    public const int MAX_ROWS = 100;

    public const string REFUSAL_NOTHING_TO_POST = 'nothing_to_post';

    public const string REFUSAL_TOO_MANY_ROWS = 'too_many_rows';

    public const string REFUSAL_UNIT_REQUIRED = 'unit_required';

    public const string REFUSAL_STALE_PREVIEW = 'stale_preview';

    public const string REFUSAL_REASON_REQUIRED = 'reason_required';

    private function __construct(
        public ?FolioManualBatch $batch,
        public bool $replayed,
        public ?string $refusal,
        public ?string $rowKey = null,
        public ?ManualRowType $rowType = null,
        public ?string $message = null,
    ) {}

    public static function posted(FolioManualBatch $batch): self
    {
        return new self($batch, false, null);
    }

    public static function replayed(FolioManualBatch $batch): self
    {
        return new self($batch, true, null);
    }

    public static function refused(
        string $refusal,
        ?string $rowKey = null,
        ?ManualRowType $rowType = null,
        ?string $message = null,
    ): self {
        return new self(null, false, $refusal, $rowKey, $rowType, $message);
    }

    public function isRefused(): bool
    {
        return $this->refusal !== null;
    }
}
