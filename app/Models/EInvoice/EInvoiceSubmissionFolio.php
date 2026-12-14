<?php

declare(strict_types=1);

namespace App\Models\EInvoice;

use App\Models\Folio\Folio;
use App\Models\Property\Property;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A folio's stay in a monthly summary. The line number lets its amounts be read back from the document.
 *
 * @property int $property_id
 * @property int $e_invoice_submission_id
 * @property int $folio_id
 * @property int $line_number
 */
#[Fillable(['property_id', 'e_invoice_submission_id', 'folio_id', 'line_number'])]
final class EInvoiceSubmissionFolio extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $primaryKey = null;

    /** @return BelongsTo<EInvoiceSubmission, $this> */
    public function submission(): BelongsTo
    {
        return $this->belongsTo(EInvoiceSubmission::class, 'e_invoice_submission_id');
    }

    /** @return BelongsTo<Folio, $this> */
    public function folio(): BelongsTo
    {
        return $this->belongsTo(Folio::class);
    }

    /** @return BelongsTo<Property, $this> */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }
}
