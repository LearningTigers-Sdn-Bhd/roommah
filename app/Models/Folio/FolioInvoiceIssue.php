<?php

declare(strict_types=1);

namespace App\Models\Folio;

use App\Models\Property\Property;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Append-only history of every invoice number issued when closing a folio.
 *
 * @property int $id
 * @property int $property_id
 * @property int $folio_id
 * @property string $invoice_number
 * @property CarbonImmutable $issued_at
 * @property int|null $issued_by
 * @property CarbonImmutable $created_at
 */
#[Fillable(['property_id', 'folio_id', 'invoice_number', 'issued_at', 'issued_by', 'created_at'])]
final class FolioInvoiceIssue extends Model
{
    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'issued_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Property, $this> */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /** @return BelongsTo<Folio, $this> */
    public function folio(): BelongsTo
    {
        return $this->belongsTo(Folio::class);
    }

    /** @return BelongsTo<User, $this> */
    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }
}
