<?php

declare(strict_types=1);

namespace App\Actions\Folio;

use App\Enums\Catalogues\TransactionKind;
use App\Models\Folio\FolioLine;
use App\Models\User;
use App\Services\Catalogues\CalculatedTax;
use Carbon\CarbonImmutable;

/**
 * Appends one Tax child line under a posted charge, preserving the charge's original service_date.
 */
final class PostLineTax
{
    public function __invoke(
        ?User $actor,
        FolioLine $charge,
        CalculatedTax $tax,
        string $key,
        string $postingDate,
        string $postingGroup,
        ?int $targetFolioId = null,
    ): FolioLine {
        $line = new FolioLine([
            'transaction_code_id' => $tax->transactionCodeId,
            'kind' => TransactionKind::Tax,
            'description' => $tax->name,
            'quantity' => 1,
            'unit_amount' => (string) $tax->amount->getAmount(),
            'amount' => (string) $tax->amount->getAmount(),
            'parent_line_id' => $charge->id,
        ]);
        $line->property_id = $charge->property_id;
        $line->folio_id = $targetFolioId ?? $charge->folio_id;
        $line->posting_group = $postingGroup;
        $line->posting_date = CarbonImmutable::parse($postingDate);
        $line->service_date = $charge->service_date;
        $line->idempotency_key = $key;
        $line->user_id = $actor?->id;
        $line->save();

        return $line->refresh();
    }
}
