<?php

declare(strict_types=1);

namespace App\Models\Platform;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $partner_id
 * @property string $email
 * @property string $token_hash
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable|null $closed_at
 * @property-read Partner $partner
 */
#[Fillable(['email', 'token_hash', 'expires_at', 'closed_at', 'invited_by'])]
#[Hidden(['token_hash'])]
final class PartnerInvitation extends Model
{
    protected $dateFormat = 'Y-m-d H:i:sP';

    /** @return BelongsTo<Partner, $this> */
    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['partner_id' => 'integer', 'expires_at' => 'immutable_datetime', 'closed_at' => 'immutable_datetime'];
    }
}
