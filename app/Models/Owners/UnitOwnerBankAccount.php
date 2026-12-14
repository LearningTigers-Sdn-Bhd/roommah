<?php

declare(strict_types=1);

namespace App\Models\Owners;

use Database\Factories\Owners\UnitOwnerBankAccountFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Where an owner is paid. The number is encrypted at rest and hidden from serialization. Read it only through
 * `masked()` unless the caller has been authorized to see it in full.
 *
 * @property int $id
 * @property int $property_id
 * @property int $unit_owner_id
 * @property string $bank_name
 * @property string $account_name
 * @property string $account_number
 * @property string|null $swift_code
 */
#[Fillable(['bank_name', 'account_name', 'account_number', 'swift_code'])]
#[Hidden(['account_number'])]
final class UnitOwnerBankAccount extends Model
{
    /** @use HasFactory<UnitOwnerBankAccountFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<UnitOwner, $this>
     */
    public function unitOwner(): BelongsTo
    {
        return $this->belongsTo(UnitOwner::class);
    }

    /**
     * Only the last four characters, for every view that is not allowed to see the full number.
     */
    public function masked(): string
    {
        return '••••'.mb_substr($this->account_number, -4);
    }

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'property_id' => 'integer',
            'unit_owner_id' => 'integer',
            'account_number' => 'encrypted',
        ];
    }
}
