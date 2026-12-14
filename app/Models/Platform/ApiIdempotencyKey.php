<?php

declare(strict_types=1);

namespace App\Models\Platform;

use App\Models\BookingEngine\BookingClient;
use App\Models\Property\Property;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The first answer to one `Idempotency-Key` on one route, kept for 24 hours so a retry gets the same answer. The
 * fingerprint of the body makes a repeat with another body answer 409 instead of replaying. See SEC-06.
 *
 * @property int $id
 * @property int $booking_client_id
 * @property int|null $property_id
 * @property string $key
 * @property string $path
 * @property string $method
 * @property string $fingerprint
 * @property int $status
 * @property string $body
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['key', 'path', 'method', 'fingerprint', 'status', 'body'])]
final class ApiIdempotencyKey extends Model
{
    /** How long a stored answer is replayed. */
    public const int RETENTION_HOURS = 24;

    /**
     * @return BelongsTo<BookingClient, $this>
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(BookingClient::class, 'booking_client_id');
    }

    /**
     * @return BelongsTo<Property, $this>
     */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }
}
