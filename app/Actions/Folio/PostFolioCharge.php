<?php

declare(strict_types=1);

namespace App\Actions\Folio;

use App\Enums\Catalogues\TransactionKind;
use App\Models\Catalogues\TransactionCode;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\User;
use App\Services\Catalogues\TaxCalculationResult;
use App\Services\Folio\QuotedDiscount;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Atomic line-writing core for a charge, its discount adjustments, and its tax children.
 * Every line written in one invocation shares a single posting_group UUID and property_id.
 */
final class PostFolioCharge
{
    /**
     * @param  list<QuotedDiscount>  $discounts
     * @param  array<int, Folio>  $taxFolios
     * @return non-empty-list<FolioLine>
     */
    public function __invoke(
        ?User $actor,
        Folio $folio,
        TransactionCode $code,
        string $description,
        int $quantity,
        Money $unitAmount,
        TaxCalculationResult $tax,
        string $key,
        string $postingDate,
        ?Model $source = null,
        ?Money $lineAmount = null,
        array $discounts = [],
        ?string $serviceDate = null,
        ?string $transferGroupId = null,
        array $taxFolios = [],
        ?string $postingGroup = null,
        ?string $notes = null,
        ?int $manualBatchId = null,
    ): array {
        if (! $tax->isCalculated() || $tax->netAmount === null) {
            throw new InvalidArgumentException('A refused tax calculation cannot be posted.');
        }

        $serviceDate ??= $postingDate;
        $group = $postingGroup ?? (string) Str::uuid();

        $charge = $this->writeLine($folio, $actor, $postingDate, $serviceDate, $key, $group, [
            'transaction_code_id' => $code->id,
            'kind' => TransactionKind::Charge,
            'description' => $description,
            'notes' => filled($notes) ? trim((string) $notes) : null,
            'quantity' => $quantity,
            'unit_amount' => (string) $unitAmount->getAmount(),
            'amount' => (string) ($lineAmount ?? $tax->netAmount)->getAmount(),
            'source_type' => $source?->getMorphClass(),
            'source_id' => $source?->getKey(),
        ], $transferGroupId, $manualBatchId);

        $lines = [$charge];

        foreach ($discounts as $discount) {
            if ($discount->transactionCodeId === null) {
                throw new InvalidArgumentException('A quoted discount must have a resolved transaction code before posting.');
            }

            $negated = (string) $discount->amount->negated()->getAmount();
            $lines[] = $this->writeLine($folio, $actor, $postingDate, $serviceDate, $discount->key, $group, [
                'transaction_code_id' => $discount->transactionCodeId,
                'kind' => TransactionKind::Adjustment,
                'description' => $discount->description,
                'quantity' => 1,
                'unit_amount' => $negated,
                'amount' => $negated,
                'parent_line_id' => $charge->id,
            ], $transferGroupId, $manualBatchId);
        }

        foreach ($tax->taxes as $component) {
            $taxAmount = (string) $component->amount->getAmount();
            $targetFolio = $taxFolios[$component->taxId] ?? $folio;
            $lines[] = $this->writeLine($targetFolio, $actor, $postingDate, $serviceDate, $key.':tax:'.$component->taxId, $group, [
                'transaction_code_id' => $component->transactionCodeId,
                'kind' => TransactionKind::Tax,
                'description' => $component->name,
                'quantity' => 1,
                'unit_amount' => $taxAmount,
                'amount' => $taxAmount,
                'parent_line_id' => $charge->id,
            ], $transferGroupId, $manualBatchId);
        }

        return $lines;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function writeLine(
        Folio $folio,
        ?User $actor,
        string $postingDate,
        string $serviceDate,
        string $key,
        string $postingGroup,
        array $attributes,
        ?string $transferGroupId,
        ?int $manualBatchId = null,
    ): FolioLine {
        $line = new FolioLine($attributes);
        $line->property_id = $folio->property_id;
        $line->folio_id = $folio->id;
        $line->posting_group = $postingGroup;
        $line->posting_date = CarbonImmutable::parse($postingDate);
        $line->service_date = CarbonImmutable::parse($serviceDate);
        $line->idempotency_key = $key;
        $line->transfer_group_id = $transferGroupId;
        $line->manual_batch_id = $manualBatchId;
        $line->user_id = $actor?->id;
        $line->save();

        return $line->refresh();
    }
}
