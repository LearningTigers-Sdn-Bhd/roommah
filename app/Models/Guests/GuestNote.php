<?php

declare(strict_types=1);

namespace App\Models\Guests;

use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Factories\Guests\GuestNoteFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An internal note on a guest. Notes are add-only.
 *
 * @property int $id
 * @property int $guest_id
 * @property int|null $author_id
 * @property string $body
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Guest $guest
 * @property-read User|null $author
 */
#[Fillable(['body'])]
final class GuestNote extends Model
{
    /** @use HasFactory<GuestNoteFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<Guest, $this>
     */
    public function guest(): BelongsTo
    {
        return $this->belongsTo(Guest::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'guest_id' => 'integer',
            'author_id' => 'integer',
        ];
    }
}
