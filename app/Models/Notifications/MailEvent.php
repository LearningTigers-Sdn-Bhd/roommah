<?php

declare(strict_types=1);

namespace App\Models\Notifications;

use App\Enums\Notifications\MailActorType;
use App\Enums\Notifications\MailStatus;
use App\Models\Property\Property;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int|null $property_id
 * @property MailActorType $actor_type
 * @property int|null $actor_user_id
 * @property string|null $notification_type
 * @property string $recipient
 * @property string $recipient_hmac
 * @property int $recipient_count
 * @property string $subject
 * @property MailStatus $status
 * @property string|null $provider_message_id
 * @property string|null $error
 * @property CarbonImmutable $sent_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Property|null $property
 * @property-read User|null $actor
 */
#[Fillable([
    'property_id',
    'actor_type',
    'actor_user_id',
    'notification_type',
    'recipient',
    'recipient_hmac',
    'recipient_count',
    'subject',
    'status',
    'provider_message_id',
    'error',
    'sent_at',
])]
final class MailEvent extends Model
{
    public const int RETENTION_DAYS = 90;

    public static function recipientHmac(string $address): string
    {
        $rawKey = (string) config('app.key');
        $key = str_starts_with($rawKey, 'base64:')
            ? (base64_decode(substr($rawKey, 7), true) ?: $rawKey)
            : $rawKey;

        return hash_hmac('sha256', strtolower(trim($address)), $key);
    }

    /**
     * @return BelongsTo<Property, $this>
     */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'actor_type' => MailActorType::class,
            'recipient' => 'encrypted',
            'recipient_count' => 'integer',
            'status' => MailStatus::class,
            'sent_at' => 'immutable_datetime',
        ];
    }
}
