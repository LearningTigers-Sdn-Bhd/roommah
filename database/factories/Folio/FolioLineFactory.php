<?php

declare(strict_types=1);

namespace Database\Factories\Folio;

use App\Enums\Catalogues\TransactionKind;
use App\Models\Catalogues\TransactionCode;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<FolioLine>
 */
final class FolioLineFactory extends Factory
{
    protected $model = FolioLine::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'folio_id' => Folio::factory(),
            'property_id' => fn (array $attributes): int => Folio::query()->whereKey($attributes['folio_id'])->value('property_id'),
            'transaction_code_id' => fn (array $attributes): int => TransactionCode::factory()->create(['property_id' => $attributes['property_id']])->id,
            'posting_group' => (string) Str::uuid(),
            'kind' => TransactionKind::Charge,
            'description' => 'Room charge',
            'notes' => null,
            'quantity' => 1,
            'unit_amount' => '100.00',
            'amount' => '100.00',
            'posting_date' => '2026-12-12',
            'service_date' => '2026-12-12',
            'source_type' => null,
            'source_id' => null,
            'parent_line_id' => null,
            'reversal_of_id' => null,
            'transfer_group_id' => null,
            'idempotency_key' => 'line:'.Str::uuid(),
            'user_id' => null,
        ];
    }
}
