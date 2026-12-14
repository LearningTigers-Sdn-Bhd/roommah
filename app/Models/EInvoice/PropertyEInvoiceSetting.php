<?php

declare(strict_types=1);

namespace App\Models\EInvoice;

use App\Enums\EInvoice\EInvoiceEnvironment;
use App\Models\Property\Property;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Secrets stay encrypted and hidden: they never reach JSON, logs or the browser.
 *
 * @property int $id
 * @property int $property_id
 * @property bool $enabled
 * @property EInvoiceEnvironment $environment
 * @property bool $consolidation_enabled
 * @property CarbonImmutable|null $live_confirmed_at
 * @property string|null $client_id
 * @property string|null $client_secret
 * @property string|null $certificate
 * @property string|null $private_key
 */
#[Fillable([
    'property_id', 'enabled', 'environment', 'consolidation_enabled', 'live_confirmed_at', 'client_id', 'client_secret',
    'certificate', 'private_key', 'supplier_name', 'supplier_tin', 'supplier_brn', 'supplier_msic', 'supplier_email',
    'supplier_phone', 'supplier_address_line1', 'supplier_city', 'supplier_postcode', 'supplier_state_code',
])]
#[Hidden(['client_secret', 'certificate', 'private_key'])]
final class PropertyEInvoiceSetting extends Model
{
    /** @return BelongsTo<Property, $this> */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'environment' => EInvoiceEnvironment::class,
            'consolidation_enabled' => 'boolean',
            'live_confirmed_at' => 'immutable_datetime',
            'client_secret' => 'encrypted',
            'certificate' => 'encrypted',
            'private_key' => 'encrypted',
        ];
    }
}
