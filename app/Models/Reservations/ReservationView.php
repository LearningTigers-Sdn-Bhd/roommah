<?php

declare(strict_types=1);

namespace App\Models\Reservations;

use App\Enums\Reservations\BuiltinReservationView;
use App\Enums\Reservations\RemarkKind;
use App\Enums\Reservations\ReservationStatus;
use App\Enums\Reservations\ReservationViewRule;
use App\Models\Companies\Company;
use App\Models\Property\Property;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Factories\Reservations\ReservationViewFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $property_id
 * @property BuiltinReservationView|null $builtin_key
 * @property string $name
 * @property string $icon
 * @property int $position
 * @property bool $is_hidden
 * @property ReservationViewRule $rule
 * @property int|null $date_offset_days
 * @property int|null $date_span_days
 * @property bool $shows_everyone
 * @property string $sort
 * @property ReservationStatus|null $status
 * @property int|null $booking_source_id
 * @property int|null $company_id
 * @property int|null $sales_person_id
 * @property int|null $market_segment_id
 * @property RemarkKind|null $remark_kind
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable([
    'builtin_key', 'name', 'icon', 'position', 'is_hidden', 'rule',
    'date_offset_days', 'date_span_days', 'shows_everyone', 'sort',
    'status', 'booking_source_id', 'company_id', 'sales_person_id',
    'market_segment_id', 'remark_kind',
])]
final class ReservationView extends Model
{
    /** @use HasFactory<ReservationViewFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'builtin_key' => BuiltinReservationView::class,
            'position' => 'integer',
            'is_hidden' => 'boolean',
            'rule' => ReservationViewRule::class,
            'date_offset_days' => 'integer',
            'date_span_days' => 'integer',
            'shows_everyone' => 'boolean',
            'status' => ReservationStatus::class,
            'remark_kind' => RemarkKind::class,
        ];
    }

    public function key(): string
    {
        return $this->builtin_key !== null ? $this->builtin_key->value : (string) $this->id;
    }

    /**
     * @return BelongsTo<Property, $this>
     */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /**
     * @return BelongsTo<BookingSource, $this>
     */
    public function bookingSource(): BelongsTo
    {
        return $this->belongsTo(BookingSource::class);
    }

    /**
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function salesPerson(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sales_person_id');
    }

    /**
     * @return BelongsTo<MarketSegment, $this>
     */
    public function marketSegment(): BelongsTo
    {
        return $this->belongsTo(MarketSegment::class);
    }
}
