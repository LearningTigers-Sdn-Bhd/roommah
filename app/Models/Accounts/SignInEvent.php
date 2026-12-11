<?php

declare(strict_types=1);

namespace App\Models\Accounts;

use App\Enums\Accounts\SignInResult;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Factories\Accounts\SignInEventFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int|null $user_id
 * @property SignInResult $result
 * @property string $ip_address
 * @property string $ip_address_hash
 * @property string|null $country_code
 * @property string|null $city
 * @property string|null $region
 * @property int|null $asn
 * @property string|null $os
 * @property string|null $browser
 * @property CarbonImmutable $occurred_at
 * @property CarbonImmutable|null $last_active_at
 * @property CarbonImmutable|null $signed_out_at
 */
#[Fillable([
    'user_id',
    'result',
    'ip_address',
    'ip_address_hash',
    'country_code',
    'city',
    'region',
    'asn',
    'os',
    'browser',
    'occurred_at',
    'last_active_at',
    'signed_out_at',
])]
final class SignInEvent extends Model
{
    /** @use HasFactory<SignInEventFactory> */
    use HasFactory;

    public const int RETENTION_DAYS = 90;

    public const string SESSION_KEY = 'sign_in_log.event_id';

    public $timestamps = false;

    public static function hashIp(string $ipAddress): string
    {
        return hash_hmac('sha256', strtolower($ipAddress), (string) config('app.key'));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'result' => SignInResult::class,
            'ip_address' => 'encrypted',
            'asn' => 'integer',
            'occurred_at' => 'immutable_datetime',
            'last_active_at' => 'immutable_datetime',
            'signed_out_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
